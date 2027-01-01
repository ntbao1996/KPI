function view() {
  const path = '/employees/' + encodeURIComponent(param('id'));
  return page({
    data: null, form: null,
    init() { this.run(() => this.load()); },
    async load() {
      this.data = await api('GET', path);
      this.form = blanks(this.data.employee);
      this.title = this.form.name || `Mã ${this.form.code}`;
    },
    remove() {
      if (!confirm(`Xóa ${this.form.name}? Chỉ xóa được khi chưa có lịch, đơn hay tài khoản đăng nhập.`)) return;
      return this.run(async () => {
        await api('POST', `${path}/delete`);
        location.href = '?page=nhan_vien';
      });
    },
    save() {
      return this.run(async () => {
        const { message } = await api('PUT', path, this.form);
        await this.load();
        return message;
      });
    },
  });
}
