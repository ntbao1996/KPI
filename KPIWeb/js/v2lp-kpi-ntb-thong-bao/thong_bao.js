function view() {
  const VIEWS = { mine: 'Của tôi', todo: 'Chờ tôi xử lý', done: 'Đã xử lý' };
  const SESSIONS = { am: 'Sáng', pm: 'Chiều' };
  const STATUS = { ok: 'Đủ lượt', missing: 'Thiếu lượt', absent: 'Vắng', holiday: 'Nghỉ lễ', pending: 'Chưa hết giờ' };
  const NOTES = { friday_unmarked: 'Thứ Sáu chưa đánh dấu mổ hay không mổ', no_friday_schedule: 'Chưa có lịch thứ Sáu không mổ', continuous: 'Làm liên tục từ 24 giờ', comp_unearned: 'Nghỉ bù nhưng chưa làm ca được bù' };
  const bad = (status) => status === 'missing' || status === 'absent';
  const counted = (level) => level === 'light' || level === 'heavy';
  const sum = (o) => Object.values(o).reduce((n, v) => n + v, 0);
  return page({
    ...faultBox(), ...markBox(),
    VIEWS, EMPTY: { mine: 'Không có lần đi trễ, về sớm nào bị tính lỗi trong tháng này.', todo: 'Không có phản hồi nào chờ bạn xử lý.', done: 'Chưa xử lý lần nào của tháng này.' },
    view: VIEWS[param('view')] ? param('view') : 'mine', month: param('month'), data: null, me: null, day: '',
    async init() {
      await this.run(() => this.loadMarks());
      this.load();
    },
    /** Ký hiệu kèm tên, ví dụ "P/2: Nghỉ phép, một buổi". */
    leaveText(key, half) {
      const m = this.markOf(key, half);
      return m.color ? `${m.text}: ${m.title}` : m.text[0].toUpperCase() + m.text.slice(1);
    },
    show(view) { this.view = view; return this.load(); },
    load() { this.pageNo.list = 1; return this.run(() => this.refetch()); },
    async refetch() {
      const month = this.month ? { month: this.month } : {};
      const [data, me] = await Promise.all([api('GET', '/timesheets/notices' + query({ view: this.view, ...month })), this.view === 'mine' ? api('GET', '/timesheets/mine' + query(month)) : null]);
      // Tải lại cùng tháng thì giữ ngày đang chọn.
      if (me && !this.day.startsWith(me.month)) this.day = me.today.startsWith(me.month) ? me.today : Object.keys(me.days).at(-1) ?? `${me.month}-01`;
      this.me = me;
      this.data = data;
      this.month = data.month;
      remember('thong_bao', { view: this.view === 'mine' ? '' : this.view, month: this.month });
      // Đã hiện ra thì coi như đã xem; nhãn Mới giữ đến lần tải sau.
      if (data.view === 'mine' && data.rows.some((x) => x.is_new)) {
        await api('POST', '/timesheets/notices/seen', { month: data.month });
        dispatchEvent(new Event('notices'));
      }
    },

    h: (minutes) => String(Math.round((minutes / 60) * 100) / 100).replace('.', ','),
    weekday: (date) => ['Chủ nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'][new Date(`${date}T00:00:00`).getDay()],
    /** Bảng trễ, sớm trống: tháng trước ngày bắt đầu báo thì nói rõ, vì ô số liệu vẫn đếm lỗi. */
    emptyText() { return this.view === 'mine' && this.data.month < this.data.from.slice(0, 7) ? `Web chỉ báo để phản hồi từ ${dmy(this.data.from)}. Các lần trước đó xem ở lịch tháng bên trên.` : this.EMPTY[this.view]; },
    /** Các ô số liệu tháng; ô làm thêm và ô nghỉ chỉ hiện khi có. */
    tiles() {
      const r = this.me.result;
      const [duties, leaves, overtime] = [sum(r.duties), sum(r.leaves), r.outside + r.holiday_overtime];
      return [
        { name: 'Trễ, sớm bị tính lỗi', value: r.light + r.heavy, unit: 'lần', bad: r.light + r.heavy > 0, note: `Nhẹ ${r.light}, nặng ${r.heavy}${r.points === null ? '' : `, điểm trừ gợi ý ${r.points}`}` },
        { name: 'Cần bổ sung', value: r.missing + r.absent, unit: 'buổi', bad: r.missing + r.absent > 0, note: `Thiếu lượt ${r.missing}, vắng ${r.absent}${r.requests_pending ? `, ${r.requests_pending} đơn chờ duyệt` : ''}` },
        { name: 'Ca trực', value: duties, unit: 'ca', bad: false, note: r.duty_issues ? `${r.duty_issues} ca thiếu lượt hoặc vắng` : 'Ca đã chấm đủ vào và ra' },
        ...(overtime ? [{ name: 'Làm thêm', value: this.h(overtime), unit: 'giờ', bad: false, note: r.holiday_overtime ? `Trong đó ngày lễ ${this.h(r.holiday_overtime)} giờ` : 'Theo đơn đã duyệt' }] : []),
        ...(leaves ? [{ name: 'Nghỉ có đăng ký', value: leaves, unit: 'buổi', bad: false, note: Object.entries(r.leaves).map(([key, n]) => `${this.markOf(key).text} ${n}`).join(', ') }] : []),
      ];
    },
    /** Lịch của một ngày, mỗi buổi một dòng. */
    plan(date) {
      const d = this.me.days[date];
      const lines = Object.entries(d?.sessions ?? {}).map(([key, s]) => `${SESSIONS[key]}: ${s.status === 'leave' ? this.leaveText(s.leave, true) : `${s.from}–${s.to}`}`);
      return [...lines, ...(d?.duty ? ['Trực: 17:00–07:00 hôm sau'] : []), ...(lines.length || d?.duty ? [] : ['Không có lịch làm'])];
    },
    /** Số ô trống trước ngày 1, tuần bắt đầu từ thứ Hai. */
    get blanksBefore() { return (new Date(`${this.me.month}-01T00:00:00`).getDay() + 6) % 7; },
    /** Mỗi ngày một ô; màu theo việc cần chú ý nhất trong ngày. */
    get calendar() {
      const [y, m] = this.me.month.split('-').map(Number);
      return Array.from({ length: new Date(y, m, 0).getDate() }, (_, i) => {
        const date = `${this.me.month}-${String(i + 1).padStart(2, '0')}`;
        const d = this.me.days[date];
        const list = Object.values(d?.sessions ?? {});
        const off = list.filter((s) => s.status === 'leave');
        const kinds = [...new Set(off.map((s) => s.leave))];
        const leave = () => kinds.map((key) => this.markOf(key, off.length < 2 || kinds.length > 1).text).join(', ');
        const fault = ['late', 'early'].flatMap((kind) => list.filter((s) => counted(s[`${kind}_level`])).map((s) => `${kind === 'late' ? 'Trễ' : 'Sớm'} ${s[kind]}p`));
        const [state, text] = list.some((s) => bad(s.status)) || bad(d?.duty?.status) ? ['bad', list.some((s) => s.status === 'missing') || d.duty?.status === 'missing' ? 'Thiếu lượt' : 'Vắng']
          : fault.length ? ['fault', fault.length > 1 ? `${fault.length} lần` : fault[0]]
          : list.some((s) => s.status === 'pending') ? ['next', `${list[0].from}–${list.at(-1).to}`]
          : list.some((s) => s.status === 'ok') ? ['ok', off.length ? leave() : 'Đủ lượt']
          : off.length ? ['leave', leave()]
          : date in this.me.holidays ? ['leave', this.markOf('holiday').text] : d?.holiday_rest ? ['leave', this.markOf('holiday', d.holiday_rest === 1).text] : ['', ''];
        return { date, state, text, duty: [d?.duty && this.markOf(d.duty.role === 'ward' ? 'ward' : 'duty').text, d?.after_duty && this.markOf('after').text].filter(Boolean).join(', ') };
      });
    },
    /** Chi tiết ngày đang chọn: [tên, nội dung, cần chú ý]. */
    facts() {
      const d = this.me.days[this.day];
      const list = this.day in this.me.holidays ? [['Ngày lễ', this.me.holidays[this.day] || 'Có', false]] : [];
      if (d?.holiday_rest) list.push(['Nghỉ bù lễ', this.leaveText('holiday', d.holiday_rest === 1), false]);
      if (!d) return [...list, ['Lịch làm', 'Không có lịch và không có lượt chấm', false]];
      for (const [key, s] of Object.entries(d.sessions)) {
        const minutes = [s.late && `trễ ${s.late} phút`, s.early && `về sớm ${s.early} phút`].filter(Boolean).join(', ');
        list.push([SESSIONS[key], s.status === 'leave' ? this.leaveText(s.leave, true) : s.status === 'holiday' ? this.leaveText('holiday', true) : `Lịch ${s.from}–${s.to}. ${s.status === 'pending' ? 'Chưa hết giờ' : s.status === 'absent' ? 'Vắng, không có lượt chấm' : `Vào ${s.in ?? '?'}, ra ${s.out ?? '?'}. ${STATUS[s.status]}`}${minutes ? `, ${minutes}` : ''}`, bad(s.status) || counted(s.late_level) || counted(s.early_level)]);
      }
      if (d.duty) list.push(['Ca trực', d.duty.status === 'pending' ? '17:00–07:00 hôm sau, chưa hết ca' : `Vào ${d.duty.in ?? '?'}, ra ${d.duty.out ?? '?'}. ${STATUS[d.duty.status]}`, bad(d.duty.status)]);
      if (d.after_duty) list.push(['Ra trực', this.leaveText('after'), false]);
      if (d.overtime) list.push(['Làm thêm', `Khai ${d.overtime.declared.join(', ')}, được ${d.overtime.minutes} phút`, false]);
      list.push(['Các lượt chấm', d.punches.join(', ') || 'Chưa có', false]);
      if (d.corrections.length) list.push(['Giờ bổ sung', d.corrections.join(', '), false]);
      if (d.edits.length) list.push(['Chỉnh giờ', d.edits.join(', '), false]);
      if (d.review.length) list.push(['Cần xem lại', `Lượt chưa rõ: ${d.review.join(', ')}`, true]);
      for (const n of d.notes) list.push(['Lưu ý', NOTES[n] ?? n, n === 'comp_unearned']);
      return list;
    },
    /** Ngày đang chọn có buổi hoặc ca thiếu lượt, vắng. */
    get incomplete() {
      const d = this.me.days[this.day];
      return !this.me.closed && Boolean(d) && (Object.values(d.sessions).some((s) => bad(s.status)) || bad(d.duty?.status));
    },
  });
}
