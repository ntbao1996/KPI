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
    save() {
      return this.run(async () => {
        const { message } = await api('PUT', path, this.form);
        await this.load();
        return message;
      });
    },
  });
}
