function view() {
  return page({
    id: param('id'), data: null, form: null,
    get path() { return '/employees/' + encodeURIComponent(this.id || 'create'); },
    init() { this.run(() => this.load()); },
    async load() {
      this.data = await api('GET', this.path);
      this.form = { ...blanks(this.data.employee), working: this.data.employee.left_on ? '0' : '1' };
      this.title = this.id ? this.form.name || `Mã ${this.form.code}` : 'Thêm nhân viên';
      document.title = `${this.title} - Chấm công`;
    },
    today: () => new Date().toLocaleDateString('sv-SE'),
    /** Còn làm thì không có ngày làm cuối cùng. */
    get body() {
      const { working, ...fields } = this.form;
      return { ...fields, left_on: working === '0' ? fields.left_on : null };
    },
    remove() {
      if (!confirm(`Xóa ${this.form.name}? Chỉ xóa được khi chưa có lịch, đơn hay tài khoản đăng nhập.`)) return;
      return this.run(async () => {
        await api('POST', `${this.path}/delete`);
        location.href = pageUrl({ page: 'nhan_vien' });
      });
    },
    save() {
      if (!this.id) return this.add();
      return this.run(async () => {
        const { message } = await api('PUT', this.path, this.body);
        await this.load();
        return message;
      });
    },
    add() {
      const plain = (name) => name.trim().replace(/\s+/g, ' ').toLowerCase();
      if (this.data.people.some((p) => plain(p.name) === plain(this.form.name)) && !confirm(`Đã có nhân viên tên ${this.form.name}. Vẫn thêm một người nữa?`)) return;
      return this.run(async () => {
        const { id, message } = await api('POST', '/employees', this.body);
        // Thêm xong thì thành trang sửa của người đó, bấm Lưu hay tải lại trang không thêm lần nữa.
        this.id = String(id);
        history.replaceState(null, '', pageUrl({ page: 'sua_nhan_vien', id }));
        await this.load();
        return message;
      });
    },
  });
}
