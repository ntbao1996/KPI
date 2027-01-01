function view() {
  const empty = () => ({ id: null, name: '', driver: 'zk', host: '', port: 4370, machine_number: 1, comm_password: '', enabled: true });
  return page({
    data: null, form: empty(), importTo: '',
    init() { this.run(() => this.load()); },
    async load() {
      this.data = await api('GET', '/devices');
      if (!this.data.devices.some((d) => d.id == this.importTo)) this.importTo = this.data.devices[0]?.id ?? '';
    },
    edit(d) {
      this.form = d ? { ...empty(), ...d, comm_password: '' } : empty();
      if (d) this.$nextTick(() => this.$refs.name.focus());
    },
    save() {
      return this.run(async () => {
        const { id, name, driver, host, port, machine_number, comm_password, enabled } = this.form;
        const saved = await api(id ? 'PUT' : 'POST', '/devices' + (id ? `/${id}` : ''), { name, driver, host, port, machine_number, comm_password, enabled });
        this.edit(null);
        await this.load();
        return saved.message;
      });
    },
    remove(d) {
      if (!confirm(`Xóa máy ${d.name}? Lượt chấm đã tải từ máy này vẫn được giữ.`)) return;
      return this.run(async () => {
        const { message } = await api('POST', `/devices/${d.id}/delete`);
        if (this.form.id === d.id) this.edit(null);
        await this.load();
        return message;
      });
    },
    /** action: test hoặc sync. Tải lại bảng cả khi lỗi, vì máy ghi lại lỗi gần nhất. */
    act(d, action) {
      return this.run(async () => {
        try {
          return (await api('POST', `/devices/${d.id}/${action}`)).message;
        } finally {
          await this.load();
        }
      });
    },
    importFile(form) {
      return this.run(async () => {
        const { message } = await api('POST', '/devices/import', new FormData(form));
        form.reset();
        await this.load();
        return message;
      });
    },
  });
}
