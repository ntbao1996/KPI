function view() {
  const empty = () => ({ id: null, username: '', name: '', role: 'employee', employee_id: '', active: '1', permissions: [] });
  return page({
    data: null, form: empty(), issued: null, resetting: null,
    init() { this.run(() => this.load()); },
    async load() { this.data = await api('GET', '/accounts'); },
    edit(a) {
      this.form = a ? { ...empty(), ...blanks(a), active: a.is_active ? '1' : '0', permissions: [...a.permissions] } : empty();
      if (a) this.$nextTick(() => this.$refs.form.scrollIntoView({ block: 'start' }));
    },
    get total() { return this.data.templates.admin.length; },
    rights(a) { return a.role === 'admin' ? 'Tất cả' : a.permissions.length ? `${a.permissions.length}/${this.total}` : 'Của mình'; },
    /** Tick quyền khác thì tick luôn Xem; bỏ Xem thì bỏ cả dòng. */
    tick(group, action, on) {
      const kept = this.form.permissions.filter((p) => (action === 'view' && !on ? !p.startsWith(`${group}.`) : p !== `${group}.${action}`));
      this.form.permissions = on ? [...new Set([...kept, `${group}.view`, `${group}.${action}`])] : kept;
    },
    fillName() { this.form.name = this.data.people.find((p) => p.id == this.form.employee_id)?.name ?? this.form.name; },
    save() {
      return this.run(async () => {
        const { id, username, name, role, active } = this.form;
        const body = { name, role, permissions: this.form.permissions, employee_id: this.form.employee_id || null, ...(id ? { is_active: active === '1' } : { username }) };
        const saved = await api(id ? 'PUT' : 'POST', '/accounts' + (id ? `/${id}` : ''), body);
        if (saved.temporary_password) this.issued = saved;
        this.edit(null);
        await this.load();
        return saved.message;
      });
    },
    reset(a) {
      return this.run(async () => {
        this.resetting = null;
        this.issued = await api('POST', `/accounts/${a.id}/password`);
        await this.load();
        return this.issued.message;
      });
    },
  });
}
