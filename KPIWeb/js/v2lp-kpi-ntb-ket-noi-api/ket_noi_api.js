function view() {
  return page({
    form: null, saved: false, changed: false, lastError: '',
    init() { this.run(() => this.load()); },
    /** showError: hiện lỗi của lần gọi trước; lỗi vừa xảy ra đã hiện ở đầu trang. */
    async load(showError = true) {
      const { connection, saved } = await api('GET', '/api-connection');
      this.form = { ...blanks(connection), password: '', active: connection.enabled ? '1' : '0' };
      this.lastError = (showError && connection.last_error) || '';
      this.saved = saved;
      this.changed = false;
    },
    get insecure() { return [this.form.login_url, this.form.list_url, this.form.department_url].some((url) => /^http:\/\//i.test(url)); },
    save() {
      return this.run(async () => {
        const { active, last_run_at, last_error, ...body } = this.form;
        const { message } = await api('PUT', '/api-connection', { ...body, enabled: active === '1' });
        await this.load();
        return message;
      });
    },
    test() {
      return this.run(async () => {
        try {
          return (await api('POST', '/api-connection/test')).message;
        } finally {
          await this.load(false);
        }
      });
    },
  });
}
