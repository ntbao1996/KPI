const API_URL = document.querySelector('meta[name="api-url"]').content;

/** Gọi API. Lỗi được ném ra dạng { errors: [câu báo lỗi] }. */
async function api(method, path, body) {
  const form = body instanceof FormData;
  let response, data;
  try {
    response = await fetch(API_URL + path, {
      method,
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(body && !form ? { 'Content-Type': 'application/json' } : {}) },
      body: body && !form ? JSON.stringify(body) : body,
    });
  } catch {
    throw { errors: ['Không gọi được ChamCongApi. Kiểm tra API đã chạy chưa.'] };
  }
  try {
    data = await response.json();
  } catch {
    throw { errors: [`API trả lời không đúng định dạng (mã ${response.status}).`] };
  }
  if (response.status === 404) throw { errors: ['Không tìm thấy dữ liệu này.'] };
  if (!response.ok) {
    throw { errors: data.errors ? Object.values(data.errors).flat() : [response.status >= 500 ? `API bị lỗi (mã ${response.status}). Xem storage/logs của ChamCongApi.` : data.message] };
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
