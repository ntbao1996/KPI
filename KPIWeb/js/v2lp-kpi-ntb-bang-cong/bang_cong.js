function view() {
  const SESSIONS = { am: 'Sáng', pm: 'Chiều' };
  const STATUS = { ok: '', missing: 'Thiếu lượt', absent: 'Vắng', holiday: '', pending: 'Chưa hết giờ', leave: 'Nghỉ' };
  const LEVELS = { ignored: 'bỏ qua', light: 'nhẹ', heavy: 'nặng', exempt: 'được miễn', unknown: 'chưa kết luận', deducted: 'đã trừ vào làm thêm', waived: 'không ghi nhận' };
  /** Tên mức đã cài; lần được trừ vào làm thêm hoặc không ghi nhận thì nói thêm. */
  const levelText = (level, name) => (name && !['deducted', 'waived'].includes(level) ? name : [name, LEVELS[level]].filter(Boolean).join(', '));
  const OPEN = { unfinished: 'Tháng chưa hết', no_schedule: 'Có ngày chưa có đợt lịch' };
  const DUTY = { normal: 'thường', surgery: 'ngày mổ', sunday: 'Chủ nhật', holiday: 'ngày lễ' };
  const NOTES = { friday_unmarked: 'Thứ Sáu chưa đánh dấu mổ', no_friday_schedule: 'Chưa có lịch thứ Sáu không mổ', continuous: 'Làm liên tục từ 24 giờ', comp_unearned: 'Nghỉ bù nhưng chưa làm ca được bù' };
  const counted = (level) => level === 'light' || level === 'heavy';
  return page({
    ...markBox(),
    f: { from: param('from'), to: param('to'), q: param('q') }, only: param('only'), data: null, NOTES,
    result: null, find: '', department: '', paper: false, DAYS: ['', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'],
    mode: ['month', 'result'].includes(param('mode')) ? param('mode') : 'day', m: { month: param('month'), q: param('q') }, monthly: null, detail: null, check: null, note: '', reason: '', sure: false,
    async init() {
      addEventListener('afterprint', () => { this.paper = false; });
      await this.run(() => this.loadMarks());
      this.show(this.mode);
    },
    remarked() { return this.mode === 'result' ? this.fetchResult(this.result.month) : this.mode === 'month' ? this.fetchMonth() : this.fetchDays(); },
    show(mode) {
      if (mode === 'result') return this.calculate();
      this.mode = mode;
      this.title = mode === 'month' ? 'Bảng công theo tháng' : '';
      return mode === 'month' ? this.loadMonth() : this.load();
    },
    /** Tháng đang xem ở tab hiện tại, là tháng mà nút Tính công sẽ tính. */
    monthInView() {
      const now = new Date().toLocaleDateString('sv').slice(0, 7);
      return (this.mode === 'result' ? this.result?.month : this.mode === 'month' ? this.m.month : (this.f.from || '').slice(0, 7)) || this.m.month || now;
    },
    /** Tính công cả tháng rồi chuyển sang tab kết quả. */
    calculate(month = this.monthInView()) {
      return this.run(async () => {
        await this.fetchResult(month);
        this.pageNo.result = 1;
        this.mode = 'result';
        this.title = 'Kết quả tính công';
        return this.result.closing ? undefined : `Đã tính công tháng ${this.my(month)} cho ${this.result.rows.length} người.`;
      });
    },
    async fetchResult(month) {
      const result = await api('GET', '/timesheets/result' + query({ month }));
      result.rows.forEach((r) => { r.find = fold(`${r.code} ${r.name} ${r.group ?? ''}`); });
      this.result = result;
      this.m.month = month;
      remember('bang_cong', { mode: 'result', month });
    },
    get departments() { return [...new Set(this.result.rows.map((r) => r.department).filter(Boolean))].sort((x, y) => x.localeCompare(y, 'vi')); },
    get found() {
      const q = fold(this.find.trim());
      return this.result.rows.filter((r) => r.find.includes(q) && (!this.department || r.department === this.department));
    },
    /** Người không có buổi nào phải làm trong tháng, thường là chưa nhập lịch. */
    idle() { return this.result.rows.filter((r) => !Object.values(r.days).some((d) => d.lines[0].length)); },
    colorOf(key) { return this.marks?.items.find((m) => m.key === key)?.color ?? ''; },
    /** Chưa kết luận thì …, bằng 0 thì để trống cho dễ nhìn. */
    total: (r, key) => (r.totals[key] === null ? '…' : r.totals[key] || ''),
    paperCell: (d) => (d ? d.lines.filter((line) => line.length).map((line) => line.map((p) => p.text).join(' ')).join('\n') + (d.fault ? '*' : '') : ''),
    print() {
      this.paper = true;
      this.$nextTick(() => window.print());
    },
    exportResult() {
      const all = this.found.length === this.result.rows.length;
      location.href = API_URL + '/timesheets/result/export' + query({ month: this.result.month, ...(all ? {} : { ids: this.found.map((r) => r.employee_id).join(',') }) });
    },
    /** Từ bảng kết quả xem lượt chấm từng ngày của một người. */
    openPerson(r) {
      this.f = { from: `${this.result.month}-01`, to: this.result.days.at(-1).date, q: r.code };
      this.only = '';
      return this.show('day');
    },
    loadMonth() { this.pageNo.month = 1; return this.run(() => this.fetchMonth()); },
    async fetchMonth() {
      this.monthly = await api('GET', '/timesheets/monthly' + query(this.m));
      this.m = { month: this.monthly.month, q: this.monthly.q };
      this.detail = this.check = null;
      remember('bang_cong', { mode: 'month', ...this.m });
    },
    openCheck() {
      return this.run(async () => {
        this.check = await api('GET', `/closings/${this.monthly.month}/check`);
        this.note = this.reason = '';
        this.sure = false;
      });
    },
    closeMonth() {
      return this.run(async () => {
        const { message } = await api('POST', `/closings/${this.check.month}`, { note: this.note });
        await this.fetchMonth();
        return message;
      });
    },
    reopen() {
      return this.run(async () => {
        const { message } = await api('POST', `/closings/${this.check.month}/reopen`, { reason: this.reason });
        await this.fetchMonth();
        return message;
      });
    },
    exportExcel() { location.href = `${API_URL}/closings/${this.monthly.month}/export`; },
    my: (month) => month.split('-').reverse().join('/'),
    open(r) {
      return this.run(async () => {
        this.detail = await api('GET', `/timesheets/monthly/${r.employee_id}` + query({ month: this.monthly.month }));
        this.$nextTick(() => this.$refs.detail.scrollIntoView({ block: 'start' }));
      });
    },
    load() {
      this.pageNo.day = 1;
      return this.run(() => this.fetchDays());
    },
    async fetchDays() {
      this.data = await api('GET', '/timesheets' + query(this.f));
      this.f = { from: this.data.from, to: this.data.to, q: this.data.q };
      remember('bang_cong', { ...this.f, only: this.only });
    },
    hasIssue(r) {
      const sessions = Object.values(r.sessions);
      return r.review.length > 0 || r.notes.includes('continuous') || r.notes.includes('comp_unearned') || ['missing', 'absent'].includes(r.duty?.status)
        || sessions.some((s) => ['missing', 'absent'].includes(s.status) || counted(s.late_level) || counted(s.early_level));
    },
    get rows() { return this.only ? this.data.rows.filter((r) => this.hasIssue(r)) : this.data.rows; },
    parts(r) {
      return Object.entries(r.sessions).map(([key, s]) => ({ key, name: SESSIONS[key], ...s, label: s.status === 'leave' ? '' : STATUS[s.status], mark: s.status === 'leave' ? this.markOf(s.leave, true) : s.status === 'holiday' ? this.markOf('holiday', true) : null }));
    },
    /** Ký hiệu của ca trực, ra trực có làm chiều và nghỉ lễ xếp trong lịch tuần. */
    dayMarks(r) {
      return [...(r.duty ? [this.markOf(r.duty.role === 'ward' ? 'ward' : 'duty')] : []), ...(r.after_duty ? [this.markOf('after')] : []), ...(r.holiday_rest ? [this.markOf('holiday', r.holiday_rest === 1)] : [])];
    },
    bad: (status) => status === 'missing' || status === 'absent',
    /** Các dòng trễ, sớm của một ngày. */
    faults(r) {
      const list = [];
      for (const s of this.parts(r)) {
        if (s.late) list.push({ text: `${s.name} trễ ${s.late} phút (${levelText(s.late_level, s.late_name)})`, bad: counted(s.late_level) });
        if (s.early) list.push({ text: `${s.name} về sớm ${s.early} phút (${levelText(s.early_level, s.early_name)})`, bad: counted(s.early_level) });
      }
      return list;
    },
    overtime: (o) => (o ? `Làm thêm khai ${o.declared.join(', ')}: được ${o.minutes} phút` : ''),
    duty(d) {
      if (!d) return '';
      const minutes = [d.late && `vào trễ ${d.late} phút`, d.early && `ra sớm ${d.early} phút`].filter(Boolean).join(', ');
      return `Trực ${DUTY[d.type]}: ${d.in ?? '?'}–${d.out ?? '?'}${STATUS[d.status] ? `, ${STATUS[d.status].toLowerCase()}` : ''}${minutes ? `, ${minutes}` : ''}`;
    },
    h: (minutes) => (minutes === null ? '…' : String(Math.round((minutes / 60) * 100) / 100)),
    duties: (r) => Object.entries(r.duties).filter(([, n]) => n).map(([key, n]) => `${DUTY[key]} ${n}`).join(', '),
    leaves(r) {
      return Object.entries(r.leaves).map(([key, n]) => {
        const m = this.markOf(key);
        return `${m.color ? `${m.text} (${m.title.toLowerCase()})` : m.text} ${n} buổi`;
      }).join(', ');
    },
    openText: (r) => r.open.map((o) => OPEN[o]).join('. '),
    todo: (r) => [[r.requests_pending, 'đơn chờ duyệt'], [r.leaves.comp_unearned, 'buổi nghỉ bù không được tính'], [r.missing, 'buổi thiếu lượt'], [r.absent, 'buổi vắng'], [r.review, 'ngày có lượt chưa rõ'], [r.duty_issues, 'ca trực thiếu lượt hoặc vắng'], [r.unknown, 'lần trễ, sớm chưa kết luận'], [r.holiday_unchosen, 'ngày lễ chưa chọn nghỉ bù hay làm thêm']]
      .filter(([n]) => n).map(([n, text]) => `${n} ${text}`),
    faultText: (x) => `${SESSIONS[x.session]} ${x.kind === 'late' ? 'trễ' : 'về sớm'} ${x.minutes} phút (${levelText(x.level, x.name)})`,
    /** Từng bước ra kết quả của một người. */
    steps(r) {
      const h = this.h;
      return [
        ['Mức chuẩn (ngày làm việc, trừ Chủ nhật và lễ, × 8 giờ)', h(r.standard)],
        ['Tổng giờ theo lịch của các buổi đủ lượt', h(r.total)],
        ...(r.credited ? [['Trong đó giờ nghỉ được hưởng', h(r.credited)]] : []),
        ['Vượt mức chuẩn', h(r.excess)], ['Thiếu so với mức chuẩn', h(r.shortage)],
        ['Làm thêm ngoài lịch được công nhận', h(r.outside)],
        ['Trừ các lần về sớm nhẹ', r.outside_early ? `−${r.outside_early} phút` : '0'],
        ['Trừ giờ thiếu', r.outside_shortage ? `−${h(r.outside_shortage)}` : '0'],
        ['Làm thêm ngoài lịch còn lại', h(r.outside_left)], ['Giờ thiếu còn lại, chỉ thống kê', h(r.shortage_left)],
        ['Làm thêm ngày lễ', h(r.holiday_overtime)],
        [`Lỗi nhẹ ${r.light} lần, lỗi nặng ${r.heavy} lần: điểm trừ gợi ý`, r.points ?? '…'],
      ];
    },
    hours: (minutes) => (minutes ? Math.round((minutes / 60) * 100) / 100 : ''),
    weekday: (date) => ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'][new Date(`${date}T00:00:00`).getDay()],
  });
}
