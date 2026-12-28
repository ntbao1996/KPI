function view() {
  return page({
    f: { q: param('q'), show: param('show') }, data: null,
    mode: param('mode') === 'map' ? 'map' : 'list', m: { group: param('group'), q: param('mode') === 'map' ? param('q') : '' }, map: null, picked: [],
    FIELDS: { name: 'Tên', position: 'Chức vụ' },
    HINTS: {
      suggested: 'Hai bên cùng họ tên. Xem chức vụ, tên đăng nhập có đúng người không rồi mới xác nhận.',
      missing: 'Gồm nhân viên trên web và các mã tải từ máy chấm công chưa biết của ai. Mã của người đã có trong danh sách thì chọn "Gắn mã cho…".',
      external: 'Ghép với nhân viên đang có, thêm thành nhân viên mới, hoặc đánh dấu không chấm công. Người trùng tên hoặc bị khóa không được gợi ý.',
      linked: 'Chỗ khác nhau chỉ đổi khi bạn chọn; không có gì tự ghi đè.',
      ignored: 'Tài khoản không phải người chấm công, ví dụ tài khoản quản trị hay tài khoản dùng chung.',
    },
    init() { this.show(this.mode); },
    show(mode) { this.mode = mode; return mode === 'map' ? this.loadMap(this.m.group) : this.load(); },
    load() {
      return this.run(async () => {
        this.data = await api('GET', '/employees' + query(this.f));
        remember('nhan_vien', this.f);
      });
    },
    loadMap(group) { return this.run(() => this.fetchMap(group)); },
    async fetchMap(group) {
      this.map = await api('GET', '/employee-links' + query({ group: group ?? '', q: this.m.q }));
      this.m = { group: this.map.group, q: this.map.q };
      this.picked = [];
      remember('nhan_vien', { mode: 'map', ...this.m });
    },
    /** Gửi thay đổi rồi tải lại nhóm đang xem. */
    change(path, body) {
      return this.run(async () => {
        const { message } = await api('POST', '/employee-links' + path, body);
        await this.fetchMap(this.map.group);
        return message;
      });
    },
    importFile() {
      return this.run(async () => {
        const { message, group } = await api('POST', '/employee-links/import', new FormData(this.$refs.file));
        this.$refs.file.reset();
        this.m.q = '';
        await this.fetchMap(group);
        return message;
      });
    },
    get picks() { return ['suggested', 'external', 'ignored'].includes(this.map.group); },
    get allPicked() { return this.picked.length === this.map.rows.length; },
    pickAll() { this.picked = this.allPicked ? [] : this.map.rows.map((r) => r.person.id); },
    link(pairs) { return this.change('', { pairs: pairs.map(([employee_id, person_id]) => ({ employee_id, person_id })) }); },
    linkPicked() { return this.link(this.map.rows.filter((r) => this.picked.includes(r.person.id)).map((r) => [r.employee.id, r.person.id])); },
    addPicked() {
      if (confirm(`Thêm ${this.picked.length} người vào danh sách nhân viên?`)) return this.change('/add', { ids: this.picked });
    },
    ignorePicked(ignored) { return this.change('/ignore', { ids: this.picked, ignored }); },
    deletePicked() {
      if (confirm(`Xóa ${this.picked.length} người khỏi danh sách đã nạp? Nạp lại file thì có lại.`)) return this.change('/people/delete', { ids: this.picked });
    },
    deleteAll() {
      const count = this.map.counts.suggested + this.map.counts.external;
      if (confirm(`Xóa tất cả ${count} người đã nạp mà chưa ghép? Người đã ghép và người không chấm công được giữ.`)) return this.change('/people/delete', { all: true });
    },
    choose(person, select) {
      const name = select.selectedOptions[0].text;
      if (select.value && confirm(`Ghép ${person.name} (hệ thống kia) với ${name}?`)) return this.link([[+select.value, person.id]]);
      select.value = '';
    },
    unlink(r) {
      if (confirm(`Bỏ ghép ${r.employee.name}?`)) return this.change(`/${r.link_id}/delete`);
    },
    apply(r, field) { return this.change(`/${r.link_id}/apply`, { field }); },
    label: (e) => (e.from_device ? `Mã ${e.code}${e.name ? `, ${e.name}` : ''}` : e.name),
    assignCode(employee, select) {
      const name = select.selectedOptions[0].text;
      if (select.value && confirm(`Gắn mã ${employee.code} cho ${name}?`)) return this.change('/assign-code', { employee_id: +select.value, code: employee.code });
      select.value = '';
    },
    /** Tìm theo tên gọi, vì họ tên đầy đủ đã không khớp. Mã trên máy chưa có tên thì hiện hết để chọn. */
    find(employee) { this.m.q = (employee.name ?? '').trim().split(/\s+/).at(-1); return this.loadMap('external'); },
    about: (p) => [p.username, p.staff_code && `mã NV ${p.staff_code}`, p.position, p.department_code && `khoa ${p.department_code}`].filter(Boolean).join(', '),
  });
}
