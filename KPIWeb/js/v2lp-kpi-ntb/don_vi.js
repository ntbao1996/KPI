function view() {
  return page({
    data: null, external: null, links: {}, apiId: '',
    init() {
      this.run(async () => {
        const data = await api('GET', '/units');
        this.data = { groups: data.groups.map(blanks), departments: data.departments.map(blanks) };
        await this.fetchExternal();
      });
    },
    save() {
      const values = (list) => Object.fromEntries(list.map((u) => [u.id, u.punches_per_day]));
      return this.run(async () => (await api('PUT', '/units', { groups: values(this.data.groups), departments: values(this.data.departments) })).message);
    },
    async fetchExternal() {
      const external = await api('GET', '/external-departments');
      this.links = Object.fromEntries(external.departments.map((d) => [d.id, String(d.department_id ?? d.suggested_id ?? '')]));
      this.external = external;
    },
    /** from: import (file đang chọn) hoặc fetch (API). */
    load(from) {
      return this.run(async () => {
        const { message } = await api('POST', `/external-departments/${from}`, from === 'import' ? new FormData(this.$refs.file) : { api_id: this.apiId });
        this.$refs.file.reset();
        await this.fetchExternal();
        return message;
      });
    },
    saveLinks() {
      return this.run(async () => {
        const links = Object.fromEntries(Object.entries(this.links).map(([id, unit]) => [id, unit || null]));
        const { message } = await api('PUT', '/external-departments', { links });
        await this.fetchExternal();
        return message;
      });
    },
  });
}
