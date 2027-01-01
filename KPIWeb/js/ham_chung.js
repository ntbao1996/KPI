const API_URL = document.querySelector('meta[name="api-url"]').content;

// Menu thu nhỏ hay mở rộng: đọc trước khi vẽ trang để menu không nháy.
const MENU_KEY = 'menu_thu_nho';
try {
  document.documentElement.classList.toggle('mini', localStorage.getItem(MENU_KEY) === '1');
} catch {} // trình duyệt chặn lưu thì menu mở rộng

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
    location.replace(query({ page: 'dang_nhap', next: location.search.slice(1) }));
    return new Promise(() => {});
  }
  if (response.status === 404) throw { errors: ['Không tìm thấy dữ liệu này.'] };
  if (!response.ok) {
    throw { errors: data.errors ? Object.values(data.errors).flat() : [response.status >= 500 ? `API bị lỗi (mã ${response.status}). Xem storage/logs của KPIApi.` : data.message] };
  }
  return data;
}

/** Ghép phần chung của mọi trang: thông báo, trạng thái đang xử lý. */
function page(own) {
  return Object.assign(own, {
    title: '', ok: '', errors: [], busy: false,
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
  });
}

const param = (name) => new URLSearchParams(location.search).get(name) ?? '';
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

/** Phần chung quanh mọi trang: menu theo quyền và đăng xuất. */
function session() {
  const LEVEL = { employee: 1, hr: 2, admin: 3 };
  return {
    account: keptAccount(), tip: '', mini: document.documentElement.classList.contains('mini'),
    async init() { this.account = await whoami; },
    can(need) { return !!this.account && !this.account.must_change_password && LEVEL[this.account.role] >= LEVEL[need]; },
    toggleMenu() {
      this.mini = !this.mini;
      this.tip = '';
      document.documentElement.classList.toggle('mini', this.mini);
      try {
        localStorage.setItem(MENU_KEY, this.mini ? '1' : '0');
      } catch {}
    },
    /** Menu thu nhỏ: hiện tên chức năng cạnh icon đang trỏ vào. */
    showTip(event) {
      const item = this.mini && matchMedia('(min-width: 901px)').matches ? event.target.closest('a, button') : null;
      if (!item) return;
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
      location.href = '?page=dang_nhap';
    },
  };
}

/** Giữ bộ lọc trên thanh địa chỉ để tải lại hoặc bấm Quay lại không mất. */
function remember(name, values) {
  const kept = Object.entries(values).filter(([, v]) => v !== '' && v != null);
  history.replaceState(null, '', query({ page: name, ...Object.fromEntries(kept) }));
}

/** "2026-12-25 07:01:02" hoặc "2026-12-25" sang 25/12/2026. */
const dmy = (s) => (s ? s.slice(0, 10).split('-').reverse().join('/') : '');
const hms = (s) => (s ? s.slice(11) : '');

/** Đổi null thành chuỗi rỗng để ô nhập hiện đúng. */
const blanks = (o) => Object.fromEntries(Object.entries(o).map(([k, v]) => [k, v ?? '']));
