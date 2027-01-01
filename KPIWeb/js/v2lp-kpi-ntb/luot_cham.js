function view() {
  return page({
    f: { from: param('from'), to: param('to'), q: param('q') }, data: null,
    init() { this.load(+param('p') || 1); },
    load(p) {
      return this.run(async () => {
        this.data = await api('GET', '/punches' + query({ ...this.f, page: p, per_page: this.pageSize }));
        this.f = { from: this.data.from, to: this.data.to, q: this.data.q };
        remember('luot_cham', { ...this.f, p });
      });
    },
    resized() { return this.load(1); },
    exportCsv() { location.href = API_URL + '/punches/export' + query(this.f); },
  });
}
