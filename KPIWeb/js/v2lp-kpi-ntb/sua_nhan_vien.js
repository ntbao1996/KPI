function view() {
  return page({
    id: param('id'), data: null, form: null,
    get path() { return '/employees/' + encodeURIComponent(this.id || 'create'); },
    init() { this.run(() => this.load()); },
    async load() {
      this.data = await api('GET', this.path);
      this.form = blanks(this.data.employee);
      this.title = this.id ? this.form.name || `Mã ${this.form.code}` : 'Thêm nhân viên';
      document.title = `${this.title} - Chấm công`;
    },
    remove() {
      if (!confirm(`Xóa ${this.form.name}? Chỉ xóa được khi chưa có lịch, đơn hay tài khoản đăng nhập.`)) return;
      return this.run(async () => {
        await api('POST', `${this.path}/delete`);
        location.href = '?page=nhan_vien';
      });
    },
    save() {
      if (!this.id) return this.add();
      return this.run(async () => {
        const { message } = await api('PUT', this.path, this.form);
        await this.load();
        return message;
      });
    },
    add() {
      const plain = (name) => name.trim().replace(/\s+/g, ' ').toLowerCase();
      if (this.data.people.some((p) => plain(p.name) === plain(this.form.name)) && !confirm(`Đã có nhân viên tên ${this.form.name}. Vẫn thêm một người nữa?`)) return;
      return this.run(async () => {
        const { id, message } = await api('POST', '/employees', this.form);
        // Thêm xong thì thành trang sửa của người đó, bấm Lưu hay tải lại trang không thêm lần nữa.
        this.id = String(id);
        history.replaceState(null, '', `?page=sua_nhan_vien&id=${id}`);
        await this.load();
        return message;
      });
    },
  });
}
