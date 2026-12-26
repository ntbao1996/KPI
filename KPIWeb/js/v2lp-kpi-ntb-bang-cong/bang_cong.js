function view() {
  const SESSIONS = { am: 'Sáng', pm: 'Chiều' };
  const STATUS = { ok: '', missing: 'Thiếu lượt', absent: 'Vắng', holiday: 'Nghỉ lễ', pending: 'Chưa hết giờ' };
  const LEVELS = { ignored: 'bỏ qua', light: 'nhẹ', heavy: 'trên 5 phút', exempt: 'được miễn', unknown: 'chưa kết luận' };
  const DUTY = { normal: 'thường', surgery: 'ngày mổ', sunday: 'Chủ nhật', holiday: 'ngày lễ' };
  const NOTES = { friday_unmarked: 'Thứ Sáu chưa đánh dấu mổ', no_friday_schedule: 'Chưa có lịch thứ Sáu không mổ', continuous: 'Làm liên tục từ 24 giờ' };
  const counted = (level) => level === 'light' || level === 'heavy';
  return page({
    f: { from: param('from'), to: param('to'), q: param('q') }, only: param('only'), data: null, NOTES,
    init() { this.load(); },
    load() {
      return this.run(async () => {
        this.data = await api('GET', '/timesheets' + query(this.f));
        this.f = { from: this.data.from, to: this.data.to, q: this.data.q };
        remember('bang_cong', { ...this.f, only: this.only });
      });
    },
    hasIssue(r) {
      const sessions = Object.values(r.sessions);
      return r.review.length > 0 || r.notes.includes('continuous') || ['missing', 'absent'].includes(r.duty?.status)
        || sessions.some((s) => ['missing', 'absent'].includes(s.status) || counted(s.late_level) || counted(s.early_level));
    },
    get rows() { return this.only ? this.data.rows.filter((r) => this.hasIssue(r)) : this.data.rows; },
    parts: (r) => Object.entries(r.sessions).map(([key, s]) => ({ key, name: SESSIONS[key], ...s, label: STATUS[s.status] })),
    bad: (status) => status === 'missing' || status === 'absent',
    /** Các dòng trễ, sớm của một ngày. */
    faults(r) {
      const list = [];
      for (const s of this.parts(r)) {
        if (s.late) list.push({ text: `${s.name} trễ ${s.late} phút (${LEVELS[s.late_level]})`, bad: counted(s.late_level) });
        if (s.early) list.push({ text: `${s.name} về sớm ${s.early} phút (${LEVELS[s.early_level]})`, bad: counted(s.early_level) });
      }
      return list;
    },
    duty(d) {
      if (!d) return '';
      const minutes = [d.late && `vào trễ ${d.late} phút`, d.early && `ra sớm ${d.early} phút`].filter(Boolean).join(', ');
      return `Trực ${DUTY[d.type]}: ${d.in ?? '?'}–${d.out ?? '?'}${STATUS[d.status] ? `, ${STATUS[d.status].toLowerCase()}` : ''}${minutes ? `, ${minutes}` : ''}`;
    },
    hours: (minutes) => (minutes ? Math.round((minutes / 60) * 100) / 100 : ''),
    weekday: (date) => ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'][new Date(`${date}T00:00:00`).getDay()],
  });
}
