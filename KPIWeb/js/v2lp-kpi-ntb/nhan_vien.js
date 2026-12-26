function view() {
  return page({
    f: { q: param('q'), show: param('show') }, data: null,
    init() { this.load(); },
    load() {
      return this.run(async () => {
        this.data = await api('GET', '/employees' + query(this.f));
        remember('nhan_vien', this.f);
      });
    },
  });
}
