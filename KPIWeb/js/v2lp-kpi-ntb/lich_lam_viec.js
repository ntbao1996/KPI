function view() {
  return page({
    data: null, periodId: param('period'), form: { name: '', starts_on: '', copy_from: '' },
    init() { this.run(() => this.load()); },
    async load() {
      this.data = await api('GET', '/schedules' + query({ period: this.periodId }));
      this.periodId = this.data.period_id ?? '';
      this.form = { name: '', starts_on: '', copy_from: this.periodId };
      remember('lich_lam_viec', { period: this.periodId });
    },
    get period() { return this.data.periods.find((p) => p.id === this.data.period_id); },
    add() {
      return this.run(async () => {
        const saved = await api('POST', '/schedules', this.form);
        this.periodId = saved.period_id;
        await this.load();
        return saved.message;
      });
    },
  });
}
