function view() {
  const DUTY = { normal: 'Thường', surgery: 'Ngày mổ', sunday: 'Chủ nhật', holiday: 'Ngày lễ' };
  const WEEKDAYS = ['', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
  return page({
    month: param('month'), data: null, DUTY, WEEKDAYS,
    init() { this.run(() => this.load()); },
    async load() {
      const data = await api('GET', '/calendar' + query({ month: this.month }));
      // Ô chọn mổ dùng chuỗi: '' chưa đánh dấu, '1' có mổ, '0' không mổ.
      data.days.forEach((d) => Object.assign(d, { surgery: d.has_surgery === null ? '' : String(+d.has_surgery), note: d.note ?? '', add: '' }));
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
        const { message } = await api('POST', '/duties', { date: d.date, employee_id: d.add });
        await this.load();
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
