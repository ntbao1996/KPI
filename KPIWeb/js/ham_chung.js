const API_URL = document.querySelector('meta[name="api-url"]').content;

// Menu thu nhỏ hay mở rộng: đọc trước khi vẽ trang để menu không nháy.
const MENU_KEY = 'menu_thu_nho';
try {
  document.documentElement.classList.toggle('mini', localStorage.getItem(MENU_KEY) === '1');
} catch {} // trình duyệt chặn lưu thì menu mở rộng

const GROUP_KEY = 'menu_mo';
/** Các menu cha đang mở, trình duyệt nhớ; nhóm của trang đang xem luôn mở lúc tải trang. */
function keptGroups() {
  let kept = [];
  try {
    kept = JSON.parse(localStorage.getItem(GROUP_KEY)) ?? [];
  } catch {}
  return Array.isArray(kept) ? kept : [];
}

/** Gọi API. Lỗi được ném ra dạng { errors: [câu báo lỗi] }. */
async function api(method, path, body) {
  const form = body instanceof FormData;
  let response, data;
  try {
    response = await fetch(API_URL + path, {
      method,
      credentials: 'include',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(body && !form ? { 'Content-Type': 'application/json' } : {}) },
      body: body && !form ? JSON.stringify(body) : body,
    });
  } catch {
    throw { errors: ['Không gọi được KPIApi. Kiểm tra API đã chạy chưa.'] };
  }
  try {
    data = await response.json();
  } catch {
    throw { errors: [`API trả lời không đúng định dạng (mã ${response.status}).`] };
  }
  // Hết phiên hoặc còn mật khẩu tạm: sang trang đăng nhập, làm xong thì quay lại đây.
  if ((response.status === 401 || data.must_change_password) && param('page') !== 'dang_nhap' && !response.ok) {
    keepAccount(null);
    location.replace(pageUrl({ page: 'dang_nhap', next: location.search.slice(1) }));
    return new Promise(() => {});
  }
  if (response.status === 404) throw { errors: ['Không tìm thấy dữ liệu này.'] };
  if (!response.ok) {
    throw { errors: data.errors ? Object.values(data.errors).flat() : [response.status >= 500 ? `API bị lỗi (mã ${response.status}). Xem storage/logs của KPIApi.` : data.message] };
  }
  return data;
}

/** Số dòng mỗi trang, trình duyệt nhớ lựa chọn gần nhất. */
const PAGE_SIZES = [10, 20, 50, 100, 200, 500];
const SIZE_KEY = 'so_dong';
function keptPageSize() {
  try {
    const size = +localStorage.getItem(SIZE_KEY);
    return PAGE_SIZES.includes(size) ? size : 20;
  } catch {
    return 20;
  }
}

/** Ghép phần chung của mọi trang: thông báo, trạng thái đang xử lý. */
function page(own) {
  return Object.assign(own, {
    title: '', ok: '', errors: [], busy: false, PAGE_SIZES, pageSize: keptPageSize(), pageNo: {},
    async run(work) {
      if (this.busy) return;
      this.busy = true;
      this.ok = '';
      this.errors = [];
      try {
        const message = await work();
        if (typeof message === 'string') this.ok = message;
      } catch (e) {
        if (!e.errors) console.error(e);
        this.errors = e.errors ?? ['Trang bị lỗi. Tải lại trang rồi thử lại.'];
      }
      this.busy = false;
    },
    lastPage(total) { return Math.max(1, Math.ceil(total / this.pageSize)); },
    /** Trang đang xem của bảng; danh sách ngắn lại thì lùi về trang cuối. */
    pageAt(key, total) { return Math.min(this.pageNo[key] ?? 1, this.lastPage(total)); },
    goPage(key, n) { this.pageNo[key] = n; },
    /** Các dòng của trang đang xem. */
    cut(list, key) {
      const from = (this.pageAt(key, list.length) - 1) * this.pageSize;
      return list.slice(from, from + this.pageSize);
    },
    /** Đổi số dòng mỗi trang cho mọi bảng. Trang tải từng phần từ máy chủ thì tự tải lại trong resized(). */
    resize(size) {
      this.pageSize = size;
      this.pageNo = {};
      try {
        localStorage.setItem(SIZE_KEY, size);
      } catch {}
      this.resized?.();
    },
    /** Ô đánh dấu ở đầu bảng: chọn hoặc bỏ chọn các dòng của trang đang xem. */
    allChosen: (ids, chosen) => ids.length > 0 && ids.every((id) => chosen.includes(id)),
    choosePage: (ids, chosen, on) => (on ? [...new Set([...chosen, ...ids])] : chosen.filter((id) => !ids.includes(id))),
  });
}

/** Tham số của trang đang mở, giải mã từ ?d=... */
function param(name) {
  const code = new URLSearchParams(location.search).get('d');
  if (param.code !== code) Object.assign(param, { code, values: new URLSearchParams((code && giaiMa(code)) ?? '') });
  return param.values?.get(name) ?? '';
}
/** Địa chỉ một trang với tham số đã mã hóa, ví dụ pageUrl({ page: 'sua_nhan_vien', id: 5 }). */
const pageUrl = (values) => '?d=' + maHoa(new URLSearchParams(values).toString());
/** Tham số gọi API, không mã hóa. */
const query = (values) => '?' + new URLSearchParams(values);

/** Người đăng nhập ở lần tải trang trước trong tab này, chỉ để vẽ menu ngay. Quyền thật do API kiểm tra. */
const ACCOUNT_KEY = 'tai_khoan';
function keepAccount(user) {
  try {
    user ? sessionStorage.setItem(ACCOUNT_KEY, JSON.stringify(user)) : sessionStorage.removeItem(ACCOUNT_KEY);
  } catch {}
}
function keptAccount() {
  try {
    return JSON.parse(sessionStorage.getItem(ACCOUNT_KEY));
  } catch {
    return null;
  }
}

/** Người đang đăng nhập; null nếu chưa. */
const whoami = api('GET', '/auth/me').catch(() => null);
whoami.then(keepAccount);

/** need: employee (ai cũng được), admin, hoặc tên quyền như "employees.edit". Chỉ để ẩn hiện; API mới là nơi chặn thật. */
function allowed(user, need) {
  if (!user || user.must_change_password) return false;
  return need === 'employee' || (need === 'admin' ? user.role === 'admin' : (user.permissions ?? []).includes(need));
}

/** Phần chung quanh mọi trang: menu theo quyền và đăng xuất. */
function session() {
  return {
    account: keptAccount(), notices: 0, tip: '', mini: document.documentElement.classList.contains('mini'),
    // Menu thu nhỏ hoặc màn hình hẹp thì danh sách con bung ra cạnh menu cha, mỗi lúc một nhóm.
    groups: [], fly: '', flyAt: {}, narrow: matchMedia('(max-width: 900px)').matches,
    async init() {
      const here = document.querySelector('nav').dataset.group;
      this.groups = [...new Set([...keptGroups(), ...(here ? [here] : [])])];
      matchMedia('(max-width: 900px)').addEventListener('change', (e) => { this.narrow = e.matches; this.closeFly(); });
      this.account = await whoami;
      addEventListener('notices', () => this.countNotices());
      this.countNotices();
    },
    /** Số cạnh mục Thông báo: lần trễ, sớm chưa xem và phản hồi chờ mình xử lý. */
    async countNotices() {
      if (!this.can('employee')) return;
      try {
        const { mine, todo } = await api('GET', '/timesheets/notices/count');
        this.notices = mine + todo;
      } catch {}
    },
    can(need) { return allowed(this.account, need); },
    get floating() { return this.mini || this.narrow; },
    groupOpen(key) { return this.floating ? this.fly === key : this.groups.includes(key); },
    closeFly() { Object.assign(this, { fly: '', flyAt: { top: '', left: '' } }); },
    toggleGroup(key, button) {
      this.tip = '';
      if (!this.floating) {
        this.groups = this.groups.includes(key) ? this.groups.filter((g) => g !== key) : [...this.groups, key];
        try {
          localStorage.setItem(GROUP_KEY, JSON.stringify(this.groups));
        } catch {}
        return;
      }
      if (this.fly === key) return this.closeFly();
      const { top, bottom, left, right } = button.getBoundingClientRect();
      const count = document.getElementById(button.getAttribute('aria-controls')).children.length;
      this.fly = key;
      this.flyAt = this.narrow ? { top: `${bottom + 6}px`, left: `${Math.max(8, Math.min(left, innerWidth - 220))}px` } : { top: `${Math.max(8, Math.min(top, innerHeight - count * 40 - 24))}px`, left: `${right + 12}px` };
    },
    toggleMenu() {
      this.mini = !this.mini;
      this.closeFly();
      this.tip = '';
      document.documentElement.classList.toggle('mini', this.mini);
      try {
        localStorage.setItem(MENU_KEY, this.mini ? '1' : '0');
      } catch {}
    },
    /** Menu thu nhỏ: hiện tên chức năng cạnh icon đang trỏ vào. */
    showTip(event) {
      const item = this.mini && matchMedia('(min-width: 901px)').matches ? event.target.closest('a, button') : null;
      if (!item || this.fly || item.closest('.items')) return;
      const { top, height, right } = item.getBoundingClientRect();
      Object.assign(this.$refs.tip.style, { top: `${top + height / 2}px`, left: `${right + 10}px` });
      this.tip = item.querySelector('.name').textContent;
    },
    async logout() {
      try {
        await api('POST', '/auth/logout');
      } catch (e) {
        return alert(`Chưa đăng xuất được. ${e.errors?.[0] ?? ''}`);
      }
      keepAccount(null);
      location.href = pageUrl({ page: 'dang_nhap' });
    },
  };
}

/** Màu có sẵn thì dùng class, màu tự chọn #rrggbb thì tô trực tiếp và lấy chữ đen hoặc trắng cho dễ đọc. */
const tint = (color) => (!color || color[0] === '#' ? '' : `mau-${color}`);
function paint(color) {
  if (!color || color[0] !== '#') return { 'background-color': '', color: '' };
  const [r, g, b] = [1, 3, 5].map((i) => (parseInt(color.slice(i, i + 2), 16) / 255) ** 2.2);
  return { 'background-color': color, color: 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.18 ? '#000' : '#fff' };
}

/** Quy tắc ghi dùng chung cho lịch làm việc và chấm công, với app/quy_tac_ghi.php và app/chu_thich.php. Trang gọi phải có remarked() để tải lại. */
const markBox = () => ({
  marks: null, markForm: null, tint, paint,
  async loadMarks() { this.marks = await api('GET', '/timesheets/marks'); },
  /** Nhãn của một ký hiệu. Loại không có ký hiệu (nghỉ tuần, nghỉ bù) thì ghi bằng chữ. */
  markOf(key, half = false) {
    const plain = { off: 'nghỉ tuần', comp_duty: 'nghỉ bù trực', comp_sunday: 'nghỉ bù Chủ nhật', comp_holiday: 'nghỉ bù lễ', comp_unearned: 'nghỉ bù không được tính' };
    const m = this.marks?.items.find((i) => i.key === key);
    return m ? { text: m.code + (half ? '/2' : ''), color: m.color, title: half ? `${m.name}, một buổi` : m.name } : { text: plain[key] ?? 'nghỉ', color: '', title: plain[key] ?? '' };
  },
  openMarks() {
    this.errors = [];
    const now = new Date();
    this.markForm = { from: `${now.toLocaleDateString('sv').slice(0, 8)}01`, items: this.marks.items.map((i) => ({ ...i, note: i.note ?? '', was: i.paid })) };
    this.$nextTick(() => this.$refs.marks.showModal());
  },
  addMark() {
    const list = this.markForm.items;
    const color = Object.keys(this.marks.colors).find((c) => !list.some((i) => i.color === c)) ?? 'xam';
    list.push({ key: null, temp: Date.now(), code: '', name: '', note: '', color, paid: false, group: 'leave', locked: false });
  },
  /** Đổi hưởng lương của loại nghỉ đang có thì phải chọn ngày áp dụng. */
  paidChanged() { return this.markForm.items.some((i) => i.key && i.group === 'leave' && i.paid !== i.was); },
  saveMarks() {
    return this.run(async () => {
      const items = this.markForm.items.map(({ key, code, name, note, color, paid }) => ({ key, code, name, note: note || null, color, paid }));
      const { message } = await api('PUT', '/timesheets/marks', { items, from: this.paidChanged() ? this.markForm.from : null });
      await this.loadMarks();
      this.$refs.marks.close();
      await this.remarked();
      return message;
    });
  },
});

/** Phản hồi và xử lý một lần đi trễ, về sớm, dùng với app/hop_tre_som.php. Trang gọi phải có refetch() để tải lại dữ liệu. */
const faultBox = () => ({
  box: null,
  tint, paint,
  faultLine: (x) => `${x.kind === 'late' ? 'Đi trễ' : 'Về sớm'} ${x.minutes} phút, buổi ${x.session === 'am' ? 'sáng' : 'chiều'} ${dmy(x.date)}`,
  /** Ai, lúc nào: "Trần A, 08:05 06/01/2027". */
  signed: (name, at) => `${name}, ${at.slice(11)} ${dmy(at)}`,
  /** act: reply (nhân viên phản hồi) hoặc decide (xử lý). */
  openBox(x, act) {
    this.errors = [];
    this.box = { ...x, act, text: act === 'reply' ? x.reason ?? '' : '' };
    this.$nextTick(() => this.$refs.box.showModal());
  },
  sendFault(action, x, extra = {}) {
    return this.run(async () => {
      const { employee_id, date, session, kind } = x;
      const { message } = await api('POST', `/timesheets/notices/${action}`, { employee_id, date, session, kind, ...extra });
      this.$refs.box.close();
      await this.refetch();
      dispatchEvent(new Event('notices'));
      return message;
    });
  },
  withdraw(x) { if (confirm(`Rút phản hồi?\n${this.faultLine(x)}`)) return this.sendFault('withdraw', x); },
  undo(x) { if (confirm(`Hủy kết quả xử lý của ${x.name}?\n${this.faultLine(x)}\n\nLần này trở lại như chưa xử lý.`)) return this.sendFault('decide', x, { decision: 'undo' }); },
});

/** Giữ bộ lọc trên thanh địa chỉ để tải lại hoặc bấm Quay lại không mất. */
function remember(name, values) {
  const kept = Object.entries(values).filter(([, v]) => v !== '' && v != null);
  history.replaceState(null, '', pageUrl({ page: name, ...Object.fromEntries(kept) }));
}

/** "2026-12-25 07:01:02" hoặc "2026-12-25" sang 25/12/2026. */
const dmy = (s) => (s ? s.slice(0, 10).split('-').reverse().join('/') : '');
const hms = (s) => (s ? s.slice(11) : '');

/** Bỏ dấu và chữ hoa, để gõ "nguyen" cũng tìm ra "Nguyễn". */
const fold = (s) => String(s ?? '').normalize('NFD').replace(/\p{M}/gu, '').replace(/đ/gi, 'd').toLowerCase();

/** Đổi null thành chuỗi rỗng để ô nhập hiện đúng. */
const blanks = (o) => Object.fromEntries(Object.entries(o).map(([k, v]) => [k, v ?? '']));
