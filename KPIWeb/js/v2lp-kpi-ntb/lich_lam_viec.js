function view() {
  const WEEKDAYS = ['', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
  const empty = () => ({ from: '', to: '' });
  return page({
    ...markBox(),
    tab: param('tab') || (param('period') ? 'fixed' : 'actual'), WEEKDAYS,
    data: null, periodId: param('period'), form: { name: '', starts_on: '', copy_from: '' },
    span: param('month') ? 'month' : 'week', month: null, monthAt: param('month'), paper: false,
    week: null, date: param('date'), q: '', department: '', pick: { s: { am: empty(), pm: empty() } }, file: null,
    init() {
      addEventListener('afterprint', () => { this.paper = false; });
      this.run(async () => { await this.loadMarks(); await this.open(); });
    },
    remarked() { return this.open(); },
    open() { return this.tab === 'fixed' ? this.load() : this.span === 'month' ? this.loadMonth() : this.loadWeek(); },
    show(tab) { return this.run(() => { this.tab = tab; return this.open(); }); },

    // Lịch thực tế
    /** Tuần hoặc tháng đang xem. */
    get sheet() { return this.span === 'month' ? this.month : this.week; },
    /** Đổi giữa lịch tuần và lịch tháng, giữ quanh ngày đang xem. */
    see(span) {
      if (span === this.span) return;
      return this.run(async () => {
        if (span === 'month') {
          this.monthAt = this.week.days[3].date.slice(0, 7); // tuần vắt hai tháng thì theo tháng có nhiều ngày hơn
          await this.loadMonth();
        } else {
          if (this.date?.slice(0, 7) !== this.monthAt) this.date = `${this.monthAt}-01`;
          await this.loadWeek();
        }
        this.span = span;
      });
    },
    async loadMonth() {
      const month = await api('GET', '/actual-schedules' + query({ month: this.monthAt }));
      month.people.forEach((e) => { e.find = fold(`${e.name} ${e.group ?? ''}`); });
      this.month = month;
      remember('lich_lam_viec', { tab: 'actual', month: month.month });
    },
    openMonth(month) { return this.run(() => { this.monthAt = month; return this.loadMonth(); }); },
    /** Từ lịch tháng mở tuần có ngày này. */
    openDay(date) { return this.run(async () => { this.date = date; await this.loadWeek(); this.span = 'week'; }); },
    colorOf(key) { return this.marks.items.find((m) => m.key === key)?.color ?? ''; },
    nameOf(p) { return this.marks.items.find((m) => m.key === p.key)?.name ?? (p.text === 'LĐ' ? 'Trực lãnh đạo' : ''); },
    /** In đủ mọi người đang lọc; lịch dài thì tên cột lặp lại ở mỗi trang. */
    print() {
      this.paper = true;
      this.$nextTick(() => window.print());
    },
    paperTitle() { return this.span === 'month' ? `Lịch làm việc tháng ${this.month.month.split('-').reverse().join('/')}` : `Lịch làm việc tuần ${dmy(this.week.week)} – ${dmy(this.week.days[6].date)}`; },
    paperNote() {
      if (this.span === 'week') return this.week.finalized ? '' : 'Lịch dự kiến, tuần chưa chốt';
      return this.month.open_weeks.length ? `Lịch dự kiến ở các tuần chưa chốt, bắt đầu: ${this.month.open_weeks.map((d) => dmy(d).slice(0, 5)).join(', ')}` : '';
    },
    paperCell: (d) => d?.parts.filter((line) => line.length).map((line) => line.map((p) => p.text).join(' ')).join('\n') ?? '',
    /** Chú thích các ký hiệu có trong bản in. */
    paperKey() {
      const used = new Set(this.shown.flatMap((e) => Object.values(e.days).flatMap((d) => d.parts.flat().map((p) => p.key))));
      const month = this.span === 'month';
      const text = this.marks.items.filter((m) => used.has(m.key) && (month || m.code !== m.name)).map((m) => `${month && m.key === 'full' ? 'X' : m.code}: ${m.name}`);
      return [...text, month && 'LĐ: Trực lãnh đạo', 'thêm /2 là một buổi'].filter(Boolean).join('; ') + '.';
    },
    download() {
      const all = this.shown.length === this.sheet.people.length;
      location.href = API_URL + '/actual-schedules/export' + query({ ...(this.span === 'month' ? { month: this.month.month } : { date: this.week.week }), ...(all ? {} : { ids: this.shown.map((e) => e.id).join(',') }), ...(this.department ? { department: this.department } : {}) });
    },
    async loadWeek() {
      const week = await api('GET', '/actual-schedules' + query(this.date ? { date: this.date } : {}));
      week.days.forEach((d) => {
        const surgery = d.has_surgery === null ? (d.weekday === 5 ? 'Chưa đánh dấu mổ' : '') : d.has_surgery ? 'Có mổ' : 'Không mổ';
        d.note = [d.is_holiday && 'Ngày lễ', surgery].filter(Boolean).join(', ');
      });
      week.people.forEach((e) => {
        e.cells = week.days.map((d) => this.cell(week, d, e.days[d.date]));
        e.find = fold(`${e.name} ${e.group ?? ''}`);
      });
      this.week = week;
      this.date = week.week;
      remember('lich_lam_viec', { tab: 'actual', date: this.date });
    },
    /** Chữ trong một ô: buổi làm và ký hiệu nghỉ ở trên, trực ở dưới. */
    cell(week, { date, weekday }, d) {
      const label = `${WEEKDAYS[weekday]} ${dmy(date)}`;
      if (!d) return { date, label, working: false, parts: [], subs: [], look: '', title: 'Chưa vào làm hoặc đã nghỉ việc' };
      const times = [d.slots.am, d.slots.pm].filter(Boolean).map((s) => `${s.from}–${s.to}`);
      const word = (text) => ({ text, color: '', title: '' });
      const half = d.sessions < 2;
      const off = Object.entries(d.leave); // [buổi, loại nghỉ]
      const works = ['am', 'pm'].filter((s) => d.slots[s] && !d.leave[s]);
      const after = d.after_duty && d.sessions === 2 && works.length === 2;
      const sameLeave = off.length === 2 && off[0][1] === off[1][1];
      const known = (key) => this.marks.items.some((i) => i.key === key);
      const parts = [
        ...(d.mark === 'custom' ? [word(times.join(', '))] : after ? [this.markOf('after')] : works.length === 2 ? [this.markOf('full')] : works.length ? [this.markOf(works[0])] : []),
        ...(d.mark === 'holiday' ? [this.markOf('holiday', half)] : d.mark === 'am_holiday' ? [this.markOf('holiday', true)] : d.mark === 'off' ? [this.markOf('rest')] : []),
        ...(sameLeave ? off.slice(0, 1) : off).filter(([, key]) => known(key)).map(([, key]) => this.markOf(key, !sameLeave)),
      ];
      // Nghỉ tuần, nghỉ bù không có ký hiệu nên ghi bằng chữ ở dòng dưới.
      const plain = [...new Set(off.map(([, key]) => key))].filter((key) => !known(key)).map((key) => word(this.markOf(key).text));
      if (!parts.length) parts.push(plain.length ? this.markOf('rest') : word('-'));
      const subs = [...(d.duty === 'leader' ? [word('trực lãnh đạo')] : d.duty ? [this.markOf(d.duty === 'ward' ? 'ward' : 'duty')] : []), ...(d.after_duty ? [word('ra trực')] : []), ...plain];
      const look = d.mark === 'off' ? 'rest' : d.mark === 'custom' || (works.length === 1 && !half) ? 'half' : '';
      return { ...d, date, label, working: true, parts, subs, look, title: [times.length ? times.join(', ') : 'Không làm', ...[...parts, ...subs].map((p) => p.title)].filter(Boolean).join('. ') };
    },
    openWeek(date) { return this.run(() => { this.date = date; return this.loadWeek(); }); },
    get departments() { return [...new Set(this.sheet.people.map((e) => e.department).filter(Boolean))].sort((x, y) => x.localeCompare(y, 'vi')); },
    get shown() {
      const q = fold(this.q.trim());
      return this.sheet.people.filter((e) => e.find.includes(q) && (!this.department || e.department === this.department));
    },
    /** Ký hiệu chọn được: ngày không có lịch cố định thì chỉ nhập giờ riêng. */
    get options() {
      const hints = { full: 'Theo lịch cố định', am: 'Chỉ làm sáng', off: 'Không làm, không bù lễ', holiday: 'Nghỉ bù ngày lễ', am_holiday: 'Làm sáng, chiều bù lễ', custom: 'Ngày không có lịch cố định' };
      const keys = this.pick.sessions === 0 ? ['full', 'custom'] : this.pick.sessions === 1 ? ['full', 'off', 'holiday'] : ['full', 'am', 'off', 'holiday', 'am_holiday'];
      const text = (k) => {
        if (k === 'full' && !this.pick.sessions) return 'Không làm';
        if (k === 'full' && this.pick.after) return `${this.markOf('after').text} (cả ngày)`;
        return k === 'holiday' && this.pick.sessions === 1 ? this.markOf('holiday', true).text : this.week.marks[k];
      };
      return keys.map((key) => ({ key, text: text(key), hint: key === 'full' && !this.pick.sessions ? 'Theo lịch cố định' : key === 'full' && this.pick.after ? 'Ra trực, làm cả buổi chiều' : hints[key], color: this.markOf(key === 'full' && this.pick.after ? 'after' : key === 'off' ? 'rest' : key).color }));
    },
    /** Loại nghỉ trong Quy tắc ghi; ngày không có lịch cố định thì không cần nghỉ. */
    get rests() { return this.pick.sessions ? this.marks.items.filter((m) => m.group === 'leave') : []; },
    get restBlocked() { return this.week.leave_blocked ?? (this.pick.id === this.week.me ? 'Bạn không tự xếp nghỉ cho mình được, hãy gửi đơn.' : this.pick.leaveLock); },
    /** Loại nghỉ đang chọn, trống là đang chọn ký hiệu làm việc. */
    get rest() { return this.pick.mark?.startsWith('leave:') ? this.pick.mark.slice(6) : ''; },
    /** Buổi => loại nghỉ muốn lưu. */
    restDay() {
      const { span, other } = this.pick;
      if (!this.rest) return {};
      return span === 'all' ? { am: this.rest, pm: this.rest } : { [span]: this.rest, [span === 'am' ? 'pm' : 'am']: other || null };
    },
    edit(e, c) {
      this.errors = [];
      const own = c.mark === 'custom' ? c.slots : {};
      const { am, pm } = c.leave;
      const span = (am && pm && am === pm) || c.sessions === 1 ? 'all' : am ? 'am' : pm ? 'pm' : 'all';
      this.pick = { id: e.id, name: e.name, date: c.date, label: c.label, mark: c.mark, sessions: c.sessions, after: c.after_duty && c.sessions === 2, reason: '', leaveLock: c.leave_lock, duty: c.duty, afterDuty: c.after_duty, span, other: am && pm && am !== pm ? pm : '', s: { am: { ...(own.am ?? empty()) }, pm: { ...(own.pm ?? empty()) } } };
      if ((am || pm) && !this.restBlocked) this.pick.mark = `leave:${am ?? pm}`;
      this.$refs.day.showModal();
    },
    saveDay() {
      return this.run(async () => {
        const { id, date, mark, s, reason } = this.pick;
        const body = { mark: this.rest ? 'full' : mark, ...(this.pick.sessions && !this.restBlocked ? { leave: this.restDay() } : {}), ...(mark === 'custom' ? { s } : {}), ...(this.week.locked ? { reason } : {}) };
        const path = `/actual-schedules/${id}/${date}`;
        const { message } = await (this.week.locked ? api('POST', `${path}/override`, body) : api('PUT', path, body));
        this.$refs.day.close();
        await this.loadWeek();
        return message;
      });
    },
    finalize() {
      if (!confirm(`Chốt lịch tuần ${dmy(this.week.week)} – ${dmy(this.week.days[6].date)}? Sau khi chốt, sửa phải có quyền riêng và ghi lý do.`)) return;
      return this.run(async () => {
        const { message } = await api('POST', `/actual-weeks/${this.week.week}/finalize`);
        await this.loadWeek();
        return message;
      });
    },

    // Lịch cố định
    async load() {
      this.data = await api('GET', '/schedules' + query({ period: this.periodId }));
      this.periodId = this.data.period_id ?? '';
      this.form = { name: '', starts_on: '', copy_from: this.periodId };
      remember('lich_lam_viec', { tab: 'fixed', period: this.periodId });
    },
    template() { location.href = `${API_URL}/schedules/${this.data.period_id}/template`; },
    /** 1-normal-am thành "T2 sáng", 5-no_surgery-pm thành "T6 không mổ chiều". */
    slotName(key) {
      const [weekday, kind, session] = key.split('-');
      return `${WEEKDAYS[weekday]}${kind === 'no_surgery' ? ' không mổ' : ''} ${session === 'am' ? 'sáng' : 'chiều'}`;
    },
    openImport() {
      this.errors = [];
      this.file = { rows: null, columns: [], only: true };
      this.$nextTick(() => this.$refs.import.showModal());
    },
    /** Gửi file lên đọc thử, chưa lưu. */
    readFile(input) {
      const [picked] = input.files;
      if (!picked) return;
      return this.run(async () => {
        this.file.rows = null;
        const form = new FormData();
        form.append('file', picked);
        try {
          const { columns, rows } = await api('POST', '/schedules/import/preview', form);
          rows.forEach((r) => { r.employee_id ??= ''; r.on = this.savable(r) && !this.clears(r); });
          Object.assign(this.file, { columns, rows });
        } finally {
          input.value = '';
        }
      });
    },
    personOf(r) { return this.data.employees.find((e) => e.id == r.employee_id); },
    /** Các buổi trong file khác với lịch đang có. */
    changes(r) {
      const now = this.personOf(r)?.slots;
      return now ? Object.entries(r.slots).map(([key, after]) => ({ key, before: now[key] ?? '', after })).filter((c) => c.before !== c.after).sort((x, y) => x.key.localeCompare(y.key)) : [];
    },
    savable(r) { return Boolean(r.employee_id) && !r.errors.length && this.changes(r).length > 0; },
    clears: (r) => Object.values(r.slots).every((s) => !s),
    chosen() { return this.file.rows?.filter((r) => r.on && this.savable(r)) ?? []; },
    problems() { return this.file.rows.filter((r) => r.errors.length || (r.note && !r.employee_id)); },
    summary() {
      const { rows } = this.file;
      const [bad, same] = [this.problems().length, rows.filter((r) => r.employee_id && !r.errors.length && !this.changes(r).length).length];
      return `Đọc được ${rows.length} dòng: ${rows.filter((r) => this.savable(r)).length} người có thay đổi, ${same} người giống lịch đang có${bad ? `, ${bad} dòng cần xem lại` : ''}.`;
    },
    saveImport() {
      return this.run(async () => {
        const rows = this.chosen().map((r) => ({ employee_id: +r.employee_id, slots: r.slots }));
        const { message } = await api('POST', `/schedules/${this.data.period_id}/import`, { rows });
        this.$refs.import.close();
        await this.load();
        return message;
      });
    },
    get period() { return this.data.periods.find((p) => p.id === this.data.period_id); },
    add() {
      return this.run(async () => {
        const saved = await api('POST', '/schedules', this.form);
        this.periodId = saved.period_id;
        await this.load();
        return saved.message;
      });
    },
  });
}
