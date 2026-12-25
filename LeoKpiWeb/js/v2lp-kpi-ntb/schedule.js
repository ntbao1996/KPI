function view() {
  const path = `/schedules/${encodeURIComponent(param('period'))}/${encodeURIComponent(param('id'))}`;
  return page({
    data: null, slots: {},
    init() { this.run(() => this.load()); },
    async load() {
      const data = await api('GET', path);
      this.slots = Object.fromEntries(data.rows.flatMap((r) => ['am', 'pm'].map((s) => {
        const key = `${r.key}-${s}`;
        return [key, data.slots[key] ?? { from: '', to: '' }];
      })));
      this.data = data;
      this.title = `Lịch của ${data.employee.name}`;
    },
    save() {
      return this.run(async () => {
        const { message } = await api('PUT', path, { s: this.slots });
        await this.load();
        return message;
      });
    },
  });
}
