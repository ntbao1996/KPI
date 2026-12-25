function view() {
  return page({
    data: null,
    init() {
      this.run(async () => {
        const data = await api('GET', '/units');
        this.data = { groups: data.groups.map(blanks), departments: data.departments.map(blanks) };
      });
    },
    save() {
      const values = (list) => Object.fromEntries(list.map((u) => [u.id, u.punches_per_day]));
      return this.run(async () => (await api('PUT', '/units', { groups: values(this.data.groups), departments: values(this.data.departments) })).message);
    },
  });
}
