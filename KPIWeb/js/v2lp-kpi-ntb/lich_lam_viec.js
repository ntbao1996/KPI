function view() {
  const WEEKDAYS = ['', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
  const LEAVES = { P: 'nghỉ phép', CD: 'nghỉ chế độ', KL: 'không lương', off: 'nghỉ tuần', comp_duty: 'bù trực', comp_sunday: 'bù CN', comp_holiday: 'bù lễ' };
  const empty = () => ({ from: '', to: '' });
  return page({
    tab: param('tab') || (param('period') ? 'fixed' : 'actual'), WEEKDAYS,
    data: null, periodId: param('period'), form: { name: '', starts_on: '', copy_from: '' },
    week: null, date: param('date'), q: '', department: '', pick: { s: { am: empty(), pm: empty() } },
    init() { this.run(() => this.open()); },
    open() { return this.tab === 'fixed' ? this.load() : this.loadWeek(); },
    show(tab) { return this.run(() => { this.tab = tab; return this.open(); }); },

    // Lịch thực tế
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
    /** Chữ trong một ô: ký hiệu ở trên, trực hoặc đơn nghỉ ở dưới. */
    cell(week, { date, weekday }, d) {
      const label = `${WEEKDAYS[weekday]} ${dmy(date)}`;
      if (!d) return { date, label, working: false, text: '', sub: '', look: '', title: 'Chưa vào làm hoặc đã nghỉ việc' };
      const times = [d.slots.am, d.slots.pm].filter(Boolean).map((s) => `${s.from}–${s.to}`);
      const text = d.mark === 'custom' ? times.join(', ') : d.mark === 'full' ? (d.sessions === 2 ? 'Cả ngày' : d.slots.am ? 'Sáng' : d.slots.pm ? 'Chiều' : '-') : d.mark === 'holiday' && d.sessions === 1 ? 'LỄ/2' : week.marks[d.mark];
      const sub = [d.duty && (d.duty === 'leader' ? 'trực lãnh đạo' : 'trực'), d.after_duty && 'ra trực', ...d.leave.map((l) => LEAVES[l] ?? l)].filter(Boolean).join(', ');
      const look = d.leave.length ? 'leave' : { am: 'half', am_holiday: 'rest', holiday: 'rest', off: 'rest', custom: 'half' }[d.mark] ?? '';
      return { ...d, date, label, working: true, text, sub, look: [look, d.duty && 'duty'].filter(Boolean).join(' '), title: times.length ? times.join(', ') : 'Không làm' };
    },
    openWeek(date) { return this.run(() => { this.date = date; return this.loadWeek(); }); },
    get departments() { return [...new Set(this.week.people.map((e) => e.department).filter(Boolean))].sort((x, y) => x.localeCompare(y, 'vi')); },
    get shown() {
      const q = fold(this.q.trim());
      return this.week.people.filter((e) => e.find.includes(q) && (!this.department || e.department === this.department));
    },
    /** Ký hiệu chọn được: ngày không có lịch cố định thì chỉ nhập giờ riêng. */
    get options() {
      const hints = { full: 'Theo lịch cố định', am: 'Chỉ làm sáng', off: 'Không làm, không bù lễ', holiday: 'Nghỉ bù ngày lễ', am_holiday: 'Làm sáng, chiều bù lễ', custom: 'Ngày không có lịch cố định' };
      const keys = this.pick.sessions === 0 ? ['full', 'custom'] : this.pick.sessions === 1 ? ['full', 'off', 'holiday'] : ['full', 'am', 'off', 'holiday', 'am_holiday'];
      return keys.map((k) => (k === 'full' && !this.pick.sessions ? [k, 'Không làm', 'Theo lịch cố định'] : k === 'holiday' && this.pick.sessions === 1 ? [k, 'LỄ/2', hints[k]] : [k, this.week.marks[k], hints[k]]));
    },
    edit(e, c) {
      this.errors = [];
      const own = c.mark === 'custom' ? c.slots : {};
      this.pick = { id: e.id, name: e.name, date: c.date, label: c.label, mark: c.mark, sessions: c.sessions, reason: '', s: { am: { ...(own.am ?? empty()) }, pm: { ...(own.pm ?? empty()) } } };
      this.$refs.day.showModal();
    },
    saveDay() {
      return this.run(async () => {
        const { id, date, mark, s, reason } = this.pick;
        const body = { mark, ...(mark === 'custom' ? { s } : {}), ...(this.week.locked ? { reason } : {}) };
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
