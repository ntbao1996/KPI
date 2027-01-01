function view() {
  const DUTY = { normal: 'Thường', surgery: 'Ngày mổ', sunday: 'Chủ nhật', holiday: 'Ngày lễ' };
  const WEEKDAYS = ['', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
  return page({
    month: param('month'), data: null, plan: null, groups: null, DUTY, WEEKDAYS,
    init() { this.run(() => this.load()); },
    async load() {
      const data = await api('GET', '/calendar' + query({ month: this.month }));
      // Ô chọn mổ dùng chuỗi: '' chưa đánh dấu, '1' có mổ, '0' không mổ.
      data.days.forEach((d) => Object.assign(d, { surgery: d.has_surgery === null ? '' : String(+d.has_surgery), note: d.note ?? '', add: '', role: 'nurse' }));
      this.data = data;
      this.month = data.month;
      remember('lich_truc', { month: this.month });
    },
    saveDay(d) {
      return this.run(async () => {
        try {
          return (await api('PUT', `/calendar/${d.date}`, { is_holiday: d.is_holiday, has_surgery: d.surgery === '' ? null : d.surgery === '1', note: d.note })).message;
        } finally {
          await this.load();
        }
      });
    },
    addDuty(d) {
      return this.run(async () => {
        const { message } = await api('POST', '/duties', { date: d.date, employee_id: d.add, role: d.role });
        await this.load();
        return message;
      });
    },
    openPlan() {
      return this.run(async () => {
        const { weekly, groups, start, previous } = await api('GET', '/duties/plan' + query({ month: this.data.month }));
        this.plan = {
          month: this.data.month, replace: false, groups, previous, start: groups.length ? String(start ?? 0) : '',
          weekly: Object.fromEntries(Object.entries(weekly).map(([role, days]) => [role, blanks(days)])),
        };
        await this.$nextTick();
        this.$refs.plan.showModal();
      });
    },
    /** follow: lấy nguyên mẫu tháng trước, không dùng phần đang chọn. */
    createMonth(follow = false) {
      const { month, replace, weekly, start } = this.plan;
      if (replace && !confirm('Xóa các ca trực đã xếp từ hôm nay đến cuối tháng rồi tạo lại?')) return;
      return this.run(async () => {
        const { message } = await api('POST', '/duties/month', { month, replace, ...(follow ? { continue: true } : { weekly, start: start === '' ? null : start }) });
        this.$refs.plan.close();
        await this.load();
        return message;
      });
    },
    names(ids) { return ids.map((id) => this.data.people.find((p) => p.id === id)?.name ?? 'người đã nghỉ').join(', '); },
    openGroups() {
      return this.run(async () => {
        const { groups } = await api('GET', '/duties/plan' + query({ month: this.data.month }));
        const list = groups.length ? groups : Array.from({ length: 5 }, () => []);
        this.groups = list.map((ids, key) => ({ key, ids: [0, 1, 2].map((k) => ids[k] ?? '') }));
        await this.$nextTick();
        this.$refs.groups.showModal();
      });
    },
    addGroup() { this.groups.push({ key: Math.max(...this.groups.map((g) => g.key)) + 1, ids: ['', '', ''] }); },
    saveGroups() {
      return this.run(async () => {
        const { message } = await api('PUT', '/duties/groups', { groups: this.groups.map((g) => g.ids) });
        this.$refs.groups.close();
        return message;
      });
    },
    removeDuty(id) {
      return this.run(async () => {
        const { message } = await api('POST', `/duties/${id}/delete`);
        await this.load();
        return message;
      });
    },
  });
}
