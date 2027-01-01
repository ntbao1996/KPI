function view() {
  const empty = () => ({ id: null, username: '', name: '', role: 'employee', employee_id: '', active: '1' });
  return page({
    tab: param('tab') === 'wait' ? 'wait' : 'list', picked: [], f: { q: '', role: '', state: '' }, w: { q: '', dept: '' }, open: false, changing: false,
    STATES: { used: 'Đang dùng', first: 'Chưa đăng nhập lần đầu', expired: 'Mật khẩu chung quá hạn', locked: 'Đã khóa', left: 'Khóa do nghỉ việc' },
    TONES: { first: 'warn', expired: 'error', locked: 'error', left: 'error' },
    data: null, form: empty(), rights: { permissions: [] }, issued: null, resetting: null, shared: { password: '', password_confirmation: '' },
    init() {
      this.$watch('f', () => { this.pageNo.list = 1; });
      // Người bị lọc ra thì bỏ chọn, để không duyệt nhầm người không nhìn thấy.
      this.$watch('w', () => {
        this.pageNo.wait = 1;
        const ids = this.waiting.map((p) => p.id);
        this.picked = this.picked.filter((id) => ids.includes(id));
      });
      this.run(() => this.load());
    },
    show(tab) {
      this.tab = tab;
      remember('tai_khoan', { tab: tab === 'list' ? '' : tab });
    },
    get rows() {
      const q = fold(this.f.q.trim());
      return this.data.accounts.filter((a) => [a.username, a.name, a.employee].some((v) => fold(v).includes(q)) && (!this.f.role || a.role === this.f.role) && (!this.f.state || this.state(a) === this.f.state));
    },
    get waiting() {
      const q = fold(this.w.q.trim());
      return this.data.proposals.filter((p) => [p.name, p.staff_code, p.username].some((v) => fold(v).includes(q)) && (!this.w.dept || p.department === this.w.dept));
    },
    get departments() { return [...new Set(this.data.proposals.map((p) => p.department).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'vi')); },
    async load() {
      const data = await api('GET', '/accounts');
      // Tính sẵn chữ của từng dòng: ô vừa đọc data vừa đọc dòng thì Alpine có lúc không vẽ lại sau khi lưu.
      for (const a of data.accounts) {
        a.role_label = data.roles[a.role];
        a.rights_label = `${a.permissions.length}/${data.templates.admin.length} quyền`;
      }
      this.data = data;
      this.picked = [];
    },
    edit(a) {
      this.form = a ? { ...empty(), ...blanks(a), active: a.is_active ? '1' : '0', was: a.role, left_on: a.left_on } : empty();
      this.open = true;
      this.$nextTick(() => {
        this.$refs.form.scrollIntoView({ block: 'nearest' });
        if (!a) this.$refs.username.focus({ preventScroll: true });
      });
    },
    get total() { return this.data.templates.admin.length; },
    state(a) { return a.left_on ? 'left' : !a.is_active ? 'locked' : a.expired ? 'expired' : a.must_change_password ? 'first' : 'used'; },
    status(a) {
      const state = this.state(a);
      return state === 'first' ? (a.expires_at ? `Chưa đăng nhập, hạn ${dmy(a.expires_at)}` : 'Chưa đổi mật khẩu tạm') : this.STATES[state];
    },
    saveDefault() {
      return this.run(async () => {
        const { message } = await api('PUT', '/accounts/default-password', this.shared);
        this.shared = { password: '', password_confirmation: '' };
        this.changing = false;
        await this.load();
        return message;
      });
    },
    approve() {
      if (!confirm(`Tạo tài khoản cho ${this.picked.length} người đang chọn? Họ đăng nhập bằng mật khẩu chung trong 7 ngày.`)) return;
      return this.run(async () => {
        const { message } = await api('POST', '/accounts/approve', { ids: this.picked });
        await this.load();
        return message;
      });
    },
    /** Tick quyền khác thì tick luôn Xem; bỏ Xem thì bỏ cả dòng. */
    tick(group, action, on) {
      const kept = this.rights.permissions.filter((p) => (action === 'view' && !on ? !p.startsWith(`${group}.`) : p !== `${group}.${action}`));
      this.rights.permissions = on ? [...new Set([...kept, `${group}.view`, `${group}.${action}`])] : kept;
    },
    openRights(a) {
      this.errors = [];
      this.rights = { ...a, permissions: [...a.permissions] };
      this.$refs.rights.showModal();
    },
    /** API không cho tài khoản còn dùng mật khẩu chung có thêm quyền, nên phải cấp mật khẩu riêng trước. */
    get needsPassword() { return Boolean(this.rights.expires_at && this.rights.permissions.length); },
    saveRights() {
      return this.run(async () => {
        if (this.needsPassword) {
          this.issued = await api('POST', `/accounts/${this.rights.id}/password`);
          this.rights.expires_at = null;
        }
        const { id, name, role, employee_id, is_active, permissions } = this.rights;
        const { message } = await api('PUT', `/accounts/${id}`, { name, role, employee_id, is_active, permissions });
        this.$refs.rights.close();
        await this.load();
        return message;
      });
    },
    fillName() { this.form.name = this.data.people.find((p) => p.id == this.form.employee_id)?.name ?? this.form.name; },
    save() {
      return this.run(async () => {
        const { id, username, name, role, active } = this.form;
        // Không gửi quyền: API giữ quyền cũ, hoặc đặt theo mẫu khi thêm mới và khi đổi vai trò.
        const body = { name, role, employee_id: this.form.employee_id || null, ...(id ? { is_active: active === '1' } : { username }) };
        const saved = await api(id ? 'PUT' : 'POST', '/accounts' + (id ? `/${id}` : ''), body);
        if (saved.temporary_password) this.issued = saved;
        this.open = false;
        await this.load();
        return saved.message;
      });
    },
    reset(a) {
      return this.run(async () => {
        this.resetting = null;
        this.issued = await api('POST', `/accounts/${a.id}/password`);
        await this.load();
        return this.issued.message;
      });
    },
  });
}
