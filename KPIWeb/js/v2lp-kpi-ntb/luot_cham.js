function view() {
  return page({
    f: { from: param('from'), to: param('to'), q: param('q'), show: param('show') }, data: null, fix: null, people: [], syncing: false,
    init() { this.load(+param('p') || 1); },
    load(p) { return this.run(() => this.fetch(p)); },
    async fetch(p) {
      this.data = await api('GET', '/punches' + query({ ...this.f, page: p, per_page: this.pageSize }));
      this.f = { from: this.data.from, to: this.data.to, q: this.data.q, show: this.data.show };
      remember('luot_cham', { ...this.f, p });
    },
    resized() { return this.load(1); },
    exportCsv() { location.href = API_URL + '/punches/export' + query(this.f); },
    when: (s) => (s ? `${s.slice(11, 16)} ${dmy(s)}` : ''),
    today() { const d = new Date(); return new Date(d - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 10); },
    /** Người còn làm vào ngày đang chọn. */
    able() { return this.people.filter((p) => !p.left || p.left >= this.fix.date); },
    /** punch: lượt cần chỉnh giờ; không có là thêm lượt thiếu. */
    openFix(punch = null) {
      return this.run(async () => {
        if (!punch) this.people = (await api('GET', '/punches/people')).people;
        this.fix = { punch, employee_id: '', date: this.data && this.data.to < this.today() ? this.data.to : this.today(), time: punch ? punch.punched_at.slice(11, 16) : '', reason: '' };
        await this.$nextTick();
        this.$refs.fix.showModal();
      });
    },
    saveFix() {
      return this.run(async () => {
        const { punch, employee_id, date, time, reason } = this.fix;
        const { message } = await api('POST', '/punches/corrections', punch ? { punch_id: punch.id, time, reason } : { employee_id, date, time, reason });
        this.$refs.fix.close();
        await this.fetch(this.data.page);
        return message;
      });
    },
    cancelFix(r) {
      if (!confirm(`Hủy ${r.original_at ? 'chỉnh giờ' : 'chấm bù'} của ${r.name} lúc ${this.when(r.punched_at)}?`)) return;
      return this.run(async () => {
        const { message } = await api('POST', `/punches/corrections/${r.correction_id}/cancel`);
        await this.fetch(this.data.page);
        return message;
      });
    },
    /** Một máy lỗi thì máy khác vẫn có thể đã tải xong, nên luôn tải lại bảng. */
    sync() {
      return this.run(async () => {
        this.syncing = true;
        try {
          return (await api('POST', '/punches/sync')).message;
        } finally {
          this.syncing = false;
          await this.fetch(1);
        }
      });
    },
  });
}
