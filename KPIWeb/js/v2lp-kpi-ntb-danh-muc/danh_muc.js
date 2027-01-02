// Trang Khoa phòng và trang Chức danh. Phần ghép với hệ thống khác chỉ có ở Khoa phòng.
function view() {
  const departments = param('page') === 'khoa_phong';
  const path = departments ? '/departments' : '/units';
  return page({
    tab: departments && param('tab') === 'external' ? 'external' : 'list', q: '', eq: '', linked: '',
    data: null, chosen: [], form: null, external: null, links: {}, picked: [], apiId: '',
    init() {
      // Dòng bị lọc ra thì bỏ chọn, để không xóa hay thêm nhầm dòng không nhìn thấy.
      this.$watch('q', () => { this.pageNo.list = 1; this.chosen = this.chosen.filter((id) => this.rows.some((r) => r.id === id)); });
      for (const f of ['eq', 'linked']) this.$watch(f, () => { this.pageNo.external = 1; this.picked = this.picked.filter((id) => this.externalRows.some((d) => d.id === id)); });
      this.run(async () => {
        const linking = departments && allowed(await whoami, 'departments.link');
        if (!linking) this.tab = 'list';
        await this.fetchRows();
        if (linking) await this.fetchExternal();
      });
    },
    show(tab) {
      this.tab = tab;
      remember('khoa_phong', { tab: tab === 'list' ? '' : tab });
    },
    get rows() { return this.data.rows.filter((r) => fold(r.name).includes(fold(this.q.trim()))); },
    get externalRows() {
      const q = fold(this.eq.trim());
      return this.external.departments.filter((d) => [d.name, d.code, d.short_code].some((v) => fold(v).includes(q)) && (!this.linked || (this.linked === 'yes') === Boolean(d.department_id)));
    },
    get linksChanged() { return this.external.departments.some((d) => String(d.department_id ?? '') !== this.links[d.id]); },
    /** Người chọn làm trưởng: người trong khoa phòng đang sửa lên trước. */
    get heads() {
      const inside = (p) => p.department_id === this.form.id;
      return [['Trong khoa phòng', this.data.people.filter(inside)], ['Khoa phòng khác', this.data.people.filter((p) => !inside(p))]].filter(([, list]) => list.length);
    },
    async fetchRows() {
      this.data = await api('GET', path);
      this.chosen = [];
    },
    edit(row) {
      this.form = { id: null, ...blanks({ name: row?.name, punches_per_day: row?.punches_per_day, ...(departments ? { head_id: row?.head_id } : {}) }), ...(row ? { id: row.id } : {}) };
      this.$nextTick(() => {
        this.$refs.name.focus({ preventScroll: true });
        this.$refs.name.form.scrollIntoView({ block: 'center' });
      });
    },
    save() {
      const { id, ...values } = this.form;
      return this.run(async () => {
        const { message } = id ? await api('PUT', `${path}/${id}`, values) : await api('POST', path, values);
        this.form = null;
        await this.fetchRows();
        return message;
      });
    },
    remove() {
      const rows = this.data.rows.filter((r) => this.chosen.includes(r.id));
      if (!confirm(`Xóa ${rows.length} dòng?\n${rows.map((r) => `- ${r.name}`).join('\n')}\n\nKhông lấy lại được trên web.`)) return;
      return this.run(async () => {
        const { message } = await api('POST', `${path}/delete`, { ids: rows.map((r) => r.id) });
        this.form = null;
        await this.fetchRows();
        return message;
      });
    },

    async fetchExternal() {
      const external = await api('GET', '/external-departments');
      this.links = Object.fromEntries(external.departments.map((d) => [d.id, String(d.department_id ?? d.suggested_id ?? '')]));
      this.picked = [];
      this.external = external;
    },
    /** Khoa phòng bên kia chưa ghép với khoa phòng nào trên web. */
    get addable() { return this.external.departments.filter((d) => !d.department_id); },
    /** Chọn khoa phòng web chưa có; bỏ qua khoa đang ẩn hoặc trùng tên khoa đang có. */
    pickNew() { this.picked = this.picked.length ? [] : this.externalRows.filter((d) => !d.department_id && !d.suggested_id && d.is_visible && !d.gone).map((d) => d.id); },
    addPicked() {
      if (!confirm(`Thêm ${this.picked.length} khoa phòng vào danh sách trên web?`)) return;
      return this.run(async () => {
        const { message } = await api('POST', '/external-departments/add', { ids: this.picked });
        // Giữ các chỗ đang chọn để ghép mà chưa lưu.
        const kept = this.links;
        await this.fetchRows();
        await this.fetchExternal();
        for (const d of this.addable) this.links[d.id] = kept[d.id] ?? this.links[d.id];
        return message;
      });
    },
    /** from: import (file đang chọn) hoặc fetch (API). */
    load(from) {
      return this.run(async () => {
        const { message } = await api('POST', `/external-departments/${from}`, from === 'import' ? new FormData(this.$refs.file) : { api_id: this.apiId });
        this.$refs.file.reset();
        await this.fetchExternal();
        return message;
      });
    },
    saveLinks() {
      return this.run(async () => {
        const links = Object.fromEntries(Object.entries(this.links).map(([id, unit]) => [id, unit || null]));
        const { message } = await api('PUT', '/external-departments', { links });
        await this.fetchExternal();
        return message;
      });
    },
  });
}
