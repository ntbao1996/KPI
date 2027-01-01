function view() {
  const empty = (type = 'token') => ({
    id: null, type, name: '', network: 'internal', url: '', timeout: 30, active: '1', password: '',
    username: '', token_path: 'token', login_format: 'json', username_field: 'username', password_field: 'password', token_header: 'Authorization', token_prefix: 'Bearer',
    token_endpoint_id: '', provides: '', method: 'GET', list_path: '',
  });
  const FIELDS = {
    token: ['login_format', 'username_field', 'password_field', 'username', 'token_path', 'token_header', 'token_prefix'],
    data: ['token_endpoint_id', 'provides', 'method', 'list_path'],
  };
  const origin = (url) => { try { return new URL(url).origin; } catch { return ''; } };
  return page({
    list: null, form: empty(), NETWORKS: { internal: 'Nội bộ', online: 'Online' },
    TYPES: { token: '1. Lấy token', data: '2. Lấy thông tin' }, PROVIDES: { departments: 'Khoa phòng', staff: 'Nhân viên' },
    init() {
      this.run(async () => {
        await this.load();
        this.edit(null);
      });
    },
    async load() { this.list = (await api('GET', '/api-endpoints')).endpoints; },
    get tokens() { return this.list.filter((e) => e.type === 'token'); },
    nameOf(id) { return this.list.find((e) => e.id === id)?.name ?? ''; },
    /** Token sắp được gửi tới máy chủ khác nơi cấp nó, và trước đó chưa được cho phép. */
    get otherServer() {
      const { id, type, url, token_endpoint_id } = this.form;
      const token = this.list.find((e) => e.id == token_endpoint_id);
      if (type !== 'data' || !token || !origin(url) || origin(url) === origin(token.url)) return false;
      const saved = this.list.find((e) => e.id === id);
      return !(saved && saved.token_endpoint_id === token.id && origin(saved.url) === origin(url));
    },
    edit(e) {
      // Có API lấy token rồi thì việc tiếp theo thường là thêm API lấy thông tin.
      this.form = e ? { ...empty(e.type), ...blanks(e), password: '', active: e.enabled ? '1' : '0' } : empty(this.tokens.length ? 'data' : 'token');
      if (!e && this.tokens.length === 1) this.form.token_endpoint_id = String(this.tokens[0].id);
      if (e) this.$nextTick(() => this.$refs.name.focus());
    },
    save() {
      return this.run(async () => {
        const { id, type, name, network, url, timeout, active, password } = this.form;
        const own = Object.fromEntries(FIELDS[type].map((key) => [key, this.form[key]]));
        const { message } = await api(id ? 'PUT' : 'POST', '/api-endpoints' + (id ? `/${id}` : ''), { type, name, network, url, timeout, enabled: active === '1', password, ...own });
        await this.load();
        this.edit(null);
        return message;
      });
    },
    /** Tải lại bảng cả khi lỗi, vì API ghi lại lỗi gần nhất. */
    test(e) {
      return this.run(async () => {
        try {
          return (await api('POST', `/api-endpoints/${e.id}/test`)).message;
        } finally {
          await this.load();
        }
      });
    },
    remove(e) {
      if (!confirm(`Xóa API ${e.name}? Dữ liệu đã tải về vẫn được giữ.`)) return;
      return this.run(async () => {
        const { message } = await api('POST', `/api-endpoints/${e.id}/delete`);
        await this.load();
        if (this.form.id === e.id) this.edit(null);
        return message;
      });
    },
  });
}
