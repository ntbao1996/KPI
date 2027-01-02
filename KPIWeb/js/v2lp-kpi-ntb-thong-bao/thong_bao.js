function view() {
  const VIEWS = { mine: 'Của tôi', todo: 'Chờ tôi xử lý', done: 'Đã xử lý' };
  return page({
    ...faultBox(),
    VIEWS, EMPTY: { mine: 'Không có lần đi trễ, về sớm nào bị tính lỗi trong tháng này.', todo: 'Không có phản hồi nào chờ bạn xử lý.', done: 'Chưa xử lý lần nào của tháng này.' },
    view: VIEWS[param('view')] ? param('view') : 'mine', month: param('month'), data: null,
    init() { this.load(); },
    show(view) { this.view = view; return this.load(); },
    load() { this.pageNo.list = 1; return this.run(() => this.refetch()); },
    async refetch() {
      const data = await api('GET', '/timesheets/notices' + query({ view: this.view, ...(this.month ? { month: this.month } : {}) }));
      this.data = data;
      this.month = data.month;
      remember('thong_bao', { view: this.view === 'mine' ? '' : this.view, month: this.month });
      // Đã hiện ra thì coi như đã xem; nhãn Mới giữ đến lần tải sau.
      if (data.view === 'mine' && data.rows.some((x) => x.is_new)) {
        await api('POST', '/timesheets/notices/seen', { month: data.month });
        dispatchEvent(new Event('notices'));
      }
    },
  });
}
