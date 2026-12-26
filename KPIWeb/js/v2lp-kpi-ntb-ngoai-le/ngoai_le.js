function view() {
  const empty = () => ({ id: null, employee_id: '', session: 'all', starts_on: '', ends_on: '', reason: '' });
  return page({
    data: null, form: empty(),
    init() { this.run(() => this.load()); },
    async load() { this.data = await api('GET', '/exemptions'); },
    edit(x) { this.form = x ? { ...empty(), ...blanks(x) } : empty(); },
    save() {
      return this.run(async () => {
        const { id, employee_id, session, starts_on, ends_on, reason } = this.form;
        const { message } = await api(id ? 'PUT' : 'POST', '/exemptions' + (id ? `/${id}` : ''), { employee_id, session, starts_on, ends_on, reason });
        this.edit(null);
        await this.load();
        return message;
      });
    },
    remove(x) {
      return this.run(async () => {
        const { message } = await api('POST', `/exemptions/${x.id}/delete`);
        if (this.form.id === x.id) this.edit(null);
        await this.load();
        return message;
      });
    },
  });
}
