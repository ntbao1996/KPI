// Bảng chọn ngày, tháng, giờ dùng chung: tự áp dụng cho mọi ô input type date, month, time.
// Ô nhập vẫn là ô gốc nên gõ tay, x-model, min, max, required chạy như cũ. Thêm data-week thì tô cả tuần;
// thêm data-from="1990" thì ô trống mở bảng năm từ quanh năm đó (ngày sinh).
// Điện thoại và trình duyệt cũ dùng bảng chọn có sẵn của máy.
(() => {
  if (!HTMLElement.prototype.showPopover || matchMedia('(pointer: coarse)').matches) return;
  document.documentElement.classList.add('chon-ngay');

  const PICKABLE = 'input:is([type="date"], [type="month"], [type="time"])';
  const DAYS = ['Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy', 'Chủ nhật'];
  const two = (n) => String(n).padStart(2, '0');
  const iso = (d) => `${String(d.getFullYear()).padStart(4, '0')}-${two(d.getMonth() + 1)}-${two(d.getDate())}`;
  const toDate = (text) => {
    const [y, m, d = 1] = text.split('-').map(Number);
    return new Date(y, m - 1, d);
  };
  const weekday = (d) => (d.getDay() + 6) % 7; // thứ Hai là 0
  const addDays = (d, n) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n);
  /** Đổi tháng, giữ ngày nếu tháng mới có; 31/01 thành 28/02. */
  const addMonths = (d, n) => new Date(d.getFullYear(), d.getMonth() + n, Math.min(d.getDate(), new Date(d.getFullYear(), d.getMonth() + n + 1, 0).getDate()));

  const box = document.createElement('div');
  box.className = 'picker';
  box.popover = 'manual';
  box.setAttribute('role', 'dialog');
  let input = null;
  let view = ''; // day, month, year, time
  let at = new Date(); // ngày đang đứng trong bảng

  const allowed = (text) => (!input.min || text >= input.min.slice(0, text.length)) && (!input.max || text <= input.max.slice(0, text.length));

  function element(tag, props = {}, ...children) {
    const { dataset, ...rest } = props;
    const el = Object.assign(document.createElement(tag), rest);
    Object.assign(el.dataset, dataset);
    el.append(...children);
    return el;
  }
  function button(text, act, { label, on, cls = '', disabled = false } = {}) {
    const b = element('button', { type: 'button', className: cls, disabled, onclick: act }, text);
    if (label) Object.assign(b, { ariaLabel: label, title: label });
    if (on !== undefined) b.setAttribute('aria-pressed', String(on));
    return b;
  }

  function put(value, done = true) {
    const target = input;
    if (done) close();
    if (target.value === value) return;
    target.value = value;
    for (const type of ['input', 'change']) target.dispatchEvent(new Event(type, { bubbles: true }));
  }

  /** Thanh trên cùng: lùi, tên đang xem, tới. */
  function head(title, step, names, up) {
    const move = (n) => () => { at = step(n); draw(); };
    return element('div', { className: 'head' },
      button('', move(-1), { label: `${names} trước`, cls: 'step back' }),
      up ? button(title, () => { view = up; draw(); }, { label: up === 'month' ? 'Chọn tháng khác' : 'Chọn năm khác', cls: 'title' }) : element('b', {}, title),
      button('', move(1), { label: `${names} sau`, cls: 'step' }));
  }
  function foot(...buttons) {
    if (!input.required && input.value) buttons.push(button('Xóa', () => put(''), { cls: 'clear', label: 'Để trống ô này' }));
    return element('div', { className: 'foot' }, ...buttons);
  }

  const views = {
    day() {
      const first = new Date(at.getFullYear(), at.getMonth(), 1);
      const start = addDays(first, -weekday(first));
      const [today, chosen] = [iso(new Date()), input.value];
      const week = 'week' in input.dataset && chosen ? iso(addDays(toDate(chosen), -weekday(toDate(chosen)))) : null;
      const cells = element('div', { className: 'cells days' }, ...['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'].map((d) => element('span', { ariaHidden: 'true' }, d)));
      for (let i = 0; i < 42; i++) {
        const d = addDays(start, i);
        const value = iso(d);
        const inWeek = week !== null && iso(addDays(d, -weekday(d))) === week;
        const b = button(String(d.getDate()), () => put(value), { on: value === chosen, disabled: !allowed(value), cls: [d.getMonth() !== at.getMonth() && 'other', value === today && 'today', weekday(d) === 6 && 'sunday', inWeek && 'week'].filter(Boolean).join(' ') });
        b.ariaLabel = `${DAYS[weekday(d)]} ${two(d.getDate())}/${two(d.getMonth() + 1)}/${d.getFullYear()}${value === today ? ', hôm nay' : ''}`;
        b.dataset.at = value;
        cells.append(b);
      }
      return [head(`Tháng ${at.getMonth() + 1}, ${at.getFullYear()}`, (n) => addMonths(at, n), 'Tháng', 'month'), cells,
        foot(button('week' in input.dataset ? 'Tuần này' : 'Hôm nay', () => put(today), { disabled: !allowed(today) }))];
    },
    month() {
      const now = iso(new Date()).slice(0, 7);
      const cells = element('div', { className: 'cells wide' }, ...Array.from({ length: 12 }, (_, i) => {
        const value = `${iso(at).slice(0, 4)}-${two(i + 1)}`;
        const pick = () => (input.type === 'month' ? put(value) : ((at = addMonths(at, i - at.getMonth())), (view = 'day'), draw()));
        const b = button(`Tháng ${i + 1}`, pick, { on: input.value.slice(0, 7) === value, disabled: !allowed(value), cls: value === now ? 'today' : '' });
        b.dataset.at = value;
        return b;
      }));
      return [head(String(at.getFullYear()), (n) => addMonths(at, n * 12), 'Năm', 'year'), cells,
        ...(input.type === 'month' ? [foot(button('Tháng này', () => put(now), { disabled: !allowed(now) }))] : [])];
    },
    year() {
      const from = at.getFullYear() - (at.getFullYear() % 12);
      const cells = element('div', { className: 'cells wide' }, ...Array.from({ length: 12 }, (_, i) => {
        const value = String(from + i);
        const b = button(value, () => { at = addMonths(at, (from + i - at.getFullYear()) * 12); view = 'month'; draw(); }, { on: input.value.slice(0, 4) === value, disabled: !allowed(value), cls: +value === new Date().getFullYear() ? 'today' : '' });
        b.dataset.at = value;
        return b;
      }));
      return [head(`${from} – ${from + 11}`, (n) => addMonths(at, n * 144), '12 năm', ''), cells];
    },
    time() {
      const [hour, minute] = input.value ? input.value.split(':') : ['', ''];
      const list = (count, step, chosen, name, pick) => element('div', { className: `cells clock ${name}` }, ...Array.from({ length: count }, (_, i) => {
        const text = two(i * step);
        const b = button(text, () => pick(text), { on: text === chosen });
        b.ariaLabel = `${text} ${name === 'hours' ? 'giờ' : 'phút'}`;
        return b;
      }));
      return [
        element('div', { className: 'head now' }, element('b', {}, `${hour || '--'}:${minute || '--'}`)),
        element('h4', {}, 'Giờ'), list(24, 1, hour, 'hours', (h) => { put(`${h}:${minute || '00'}`, false); draw(); }),
        element('h4', {}, 'Phút'), list(12, 5, minute, 'minutes', (m) => put(`${hour || '00'}:${m}`)),
        element('p', {}, 'Phút lẻ thì gõ thẳng vào ô.'),
        foot(button('Xong', close)),
      ];
    },
  };

  function draw() {
    const inside = box.contains(document.activeElement);
    const label = document.activeElement?.ariaLabel;
    box.replaceChildren(...views[view]());
    // Vẽ lại thì giữ con trỏ ở nút vừa bấm, để dùng bàn phím không bị mất chỗ.
    if (inside) ([...box.querySelectorAll('button:not(:disabled)')].find((b) => label && b.ariaLabel === label) ?? current())?.focus();
    place();
  }
  const current = () => box.querySelector(`[data-at="${iso(at).slice(0, { day: 10, month: 7, year: 4 }[view])}"]:not(:disabled), .hours [aria-pressed="true"]`) ?? box.querySelector('.cells button:not(:disabled)');

  function place() {
    const r = input.getBoundingClientRect();
    const { offsetWidth: w, offsetHeight: h } = box;
    const below = r.bottom + 6 + h <= innerHeight || r.top < h + 6;
    box.style.left = `${Math.max(8, Math.min(r.left, innerWidth - w - 8))}px`;
    box.style.top = `${Math.max(8, below ? Math.min(r.bottom + 6, innerHeight - h - 8) : r.top - h - 6)}px`;
  }

  function open(target, focus) {
    if (input && input !== target) close();
    input = target;
    view = { date: 'day', month: 'month', time: 'time' }[input.type];
    at = input.type !== 'time' && input.value ? toDate(input.value) : new Date();
    if (!input.value && input.type !== 'time') {
      if (input.dataset.from) { at = new Date(+input.dataset.from, 0, 1); view = 'year'; }
      if (input.max && iso(at) > input.max) at = toDate(input.max);
      if (input.min && iso(at) < input.min) at = toDate(input.min);
    }
    box.ariaLabel = { date: 'Chọn ngày', month: 'Chọn tháng', time: 'Chọn giờ' }[input.type];
    // Hộp thoại đang mở chặn mọi thứ bên ngoài nó, nên bảng chọn phải nằm trong hộp thoại.
    (input.closest('dialog') ?? document.body).append(box);
    box.showPopover();
    draw();
    if (focus) current()?.focus();
  }
  function close() {
    if (!input) return;
    const target = input;
    const inside = box.contains(document.activeElement);
    input = null;
    if (box.isConnected && box.matches(':popover-open')) box.hidePopover();
    if (inside) target.focus();
  }

  const usable = (el) => el instanceof HTMLInputElement && el.matches(PICKABLE) && !el.disabled && !el.readOnly;
  document.addEventListener('click', (e) => {
    if (!usable(e.target)) return;
    e.preventDefault(); // Firefox không mở bảng chọn của nó
    if (input !== e.target) open(e.target);
  });
  // Bấm trong bảng thì ô nhập không mất con trỏ.
  box.addEventListener('mousedown', (e) => e.preventDefault());
  document.addEventListener('pointerdown', (e) => {
    if (input && e.target !== input && !box.contains(e.target)) close();
  }, true);
  document.addEventListener('focusin', (e) => {
    if (input && e.target !== input && !box.contains(e.target)) close();
  });
  // Gõ tay thì bảng đi theo.
  document.addEventListener('input', (e) => {
    if (e.target !== input || !e.isTrusted) return;
    if (input.type !== 'time' && input.value && toDate(input.value).getFullYear() > 999) at = toDate(input.value);
    draw();
  });
  addEventListener('resize', () => input && place());
  addEventListener('scroll', (e) => {
    if (input && !box.contains(e.target)) input.isConnected ? place() : close();
  }, true);
  document.addEventListener('close', (e) => { if (input && e.target.contains(input)) close(); }, true);

  document.addEventListener('keydown', (e) => {
    if (usable(e.target) && (e.key === ' ' || e.key === 'F4' || (e.altKey && e.key === 'ArrowDown'))) {
      e.preventDefault();
      return open(e.target, true);
    }
    if (!input) return;
    if (e.key === 'Escape' || (e.key === 'Enter' && e.target === input)) {
      // Esc chỉ đóng bảng chọn, không đóng hộp thoại bên dưới; Enter vẫn gửi form.
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); }
      return close();
    }
    const cells = e.target.closest?.('.picker .cells');
    if (!cells) return;
    const wide = { day: 7, month: 3, year: 3, time: 6 }[view];
    const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -wide, ArrowDown: wide }[e.key];
    const page = { PageUp: -1, PageDown: 1 }[e.key];
    if (step === undefined && page === undefined) return;
    e.preventDefault();
    if (view === 'time') {
      const all = [...box.querySelectorAll('.cells button')];
      return all[all.indexOf(e.target) + (step ?? 0)]?.focus();
    }
    const here = toDate(e.target.dataset.at.padEnd(7, '-01'));
    at = page ? addMonths(at, page * { day: 1, month: 12, year: 144 }[view]) : view === 'day' ? addDays(toDate(e.target.dataset.at), step) : addMonths(here, step * (view === 'year' ? 12 : 1));
    draw();
    current()?.focus();
  }, true);
})();
