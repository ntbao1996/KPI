function view() {
  const WEEKDAYS = ['', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
  const empty = () => ({ from: '', to: '' });
  return page({
    tab: param('tab') || (param('period') ? 'fixed' : 'actual'), WEEKDAYS,
    data: null, periodId: param('period'), form: { name: '', starts_on: '', copy_from: '' },
    week: null, date: param('date'), q: '', onlyChanged: false, form2: { s: { am: empty(), pm: empty() } },
    init() { this.run(() => this.open()); },
    open() { return this.tab === 'fixed' ? this.load() : this.loadWeek(); },
    show(tab) { return this.run(() => { this.tab = tab; return this.open(); }); },

    // Lịch thực tế
    async loadWeek() {
      const week = await api('GET', '/actual-schedules' + query(this.date ? { date: this.date } : {}));
      const text = (s) => (s ? `${s.from}–${s.to}` : '-');
      week.people.forEach((e) => {
        e.cells = week.days.map(({ date, weekday }) => {
          const d = e.days[date];
          const title = !d.working ? 'Chưa vào làm hoặc đã nghỉ việc' : d.changed ? 'Đã sửa, khác lịch cố định' : 'Theo lịch cố định';
          return { ...d, date, title, am: text(d.slots.am), pm: text(d.slots.pm), label: `${WEEKDAYS[weekday]} ${dmy(date)}` };
        });
        e.find = fold(`${e.name} ${e.group ?? ''}`);
      });
      this.week = week;
      this.date = week.week;
      remember('lich_lam_viec', { tab: 'actual', date: this.date });
    },
    openWeek(date) { return this.run(() => { this.date = date; return this.loadWeek(); }); },
    get shown() {
      const q = fold(this.q.trim());
      return this.week.people.filter((e) => e.find.includes(q) && (!this.onlyChanged || e.cells.some((c) => c.changed)));
    },
    edit(e, c) {
      this.errors = [];
      this.form2 = { id: e.id, name: e.name, date: c.date, label: c.label, changed: c.changed, s: { am: { ...(c.slots.am ?? empty()) }, pm: { ...(c.slots.pm ?? empty()) } } };
      this.$refs.day.showModal();
    },
    saveDay() { return this.change('PUT', '', { s: this.form2.s }); },
    resetDay() { return this.change('POST', '/delete'); },
    change(method, tail, body) {
      return this.run(async () => {
        const { message } = await api(method, `/actual-schedules/${this.form2.id}/${this.form2.date}${tail}`, body);
        this.$refs.day.close();
        await this.loadWeek();
        return message;
      });
    },

    // Lịch cố định
    async load() {
      this.data = await api('GET', '/schedules' + query({ period: this.periodId }));
      this.periodId = this.data.period_id ?? '';
      this.form = { name: '', starts_on: '', copy_from: this.periodId };
      remember('lich_lam_viec', { tab: 'fixed', period: this.periodId });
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
