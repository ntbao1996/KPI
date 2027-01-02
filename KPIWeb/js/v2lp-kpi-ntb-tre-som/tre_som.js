function view() {
  const SESSIONS = { am: 'Sáng', pm: 'Chiều' };
  const KINDS = { late: 'Đi trễ', early: 'Về sớm' };
  const LEVELS = { ignored: 'Bỏ qua', exempt: 'Được miễn', unknown: 'Chưa kết luận', waived: 'Không ghi nhận' };
  const counted = (level) => level === 'light' || level === 'heavy';
  const iso = (d) => new Date(d - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 10);
  /** Khoảng ngày chọn nhanh, không vượt quá hôm nay. */
  const ranges = () => {
    const now = new Date();
    const day = (y, m, d) => iso(new Date(y, m, d));
    const [y, m, d] = [now.getFullYear(), now.getMonth(), now.getDate()];
    return {
      yesterday: ['Hôm qua', day(y, m, d - 1), day(y, m, d - 1)], today: ['Hôm nay', iso(now), iso(now)],
      week: ['Tuần này', day(y, m, d - ((now.getDay() + 6) % 7)), iso(now)],
      month: ['Tháng này', day(y, m, 1), iso(now)], previous: ['Tháng trước', day(y, m - 1, 1), day(y, m, 0)],
    };
  };
  const [, first, last] = ranges().month;
  return page({
    ...faultBox(),
    f: { from: param('from') || first, to: param('to') || last, q: param('q') }, kind: param('kind'), level: param('level'), mode: param('mode') === 'each' ? 'each' : 'people', person: null,
    data: null, all: [], rules: null, ruleKind: 'late', form: null, KINDS, SESSIONS, RANGES: ranges(),
    init() { this.load(); },
    load() { return this.run(() => this.fetch()); },
    async fetch() {
      const [data, late, early, feedback] = await Promise.all([api('GET', '/timesheets' + query(this.f)), api('GET', '/timesheets/late-rule'), api('GET', '/timesheets/early-rule'), api('GET', '/timesheets/notices/between' + query({ from: this.f.from, to: this.f.to }))]);
      const replies = Object.fromEntries(feedback.rows.map((x) => [`${x.employee_id}-${x.date}-${x.session}-${x.kind}`, x]));
      this.rules = { late, early };
      this.all = data.rows.flatMap((r) => Object.entries(r.sessions).flatMap(([session, s]) => Object.keys(KINDS).filter((kind) => s[kind]).map((kind) => ({
        key: `${r.employee_id}-${r.date}-${session}-${kind}`, employee_id: r.employee_id, code: r.code, name: r.name, group: r.group, date: r.date, session, kind,
        due: kind === 'late' ? s.from : s.to, at: kind === 'late' ? s.in : s.out, minutes: s[kind], level: s[`${kind}_level`], label: (s[`${kind}_level`] !== 'waived' && s[`${kind}_name`]) || LEVELS[s[`${kind}_level`]], color: (s[`${kind}_level`] !== 'waived' && s[`${kind}_color`]) || 'xam', edits: r.edits ?? [],
        decidable: feedback.decidable.includes(r.employee_id), ...replies[`${r.employee_id}-${r.date}-${session}-${kind}`],
      }))));
      this.data = data;
      this.f = { from: data.from, to: data.to, q: data.q };
      this.person = null;
      this.shown();
    },
    /** Sau khi xử lý một lần: tải lại mà giữ nguyên người và trang đang xem. */
    async refetch() {
      const kept = [this.person, { ...this.pageNo }];
      await this.fetch();
      [this.person, this.pageNo] = kept;
    },
    counted: (x) => counted(x.level),
    /** Quy tắc của loại đang mở trong hộp thoại. */
    get rule() { return this.rules[this.ruleKind]; },
    openRule(kind) {
      this.errors = [];
      this.ruleKind = kind;
      this.form = { from: first, levels: this.rule.today.map((l) => ({ ...l, to: l.to ?? '', key: `${kind}-${l.name}` })) };
      this.$nextTick(() => this.$refs.rule.showModal());
    },
    saveRule() {
      return this.run(async () => {
        const { message } = await api('PUT', `/timesheets/${this.ruleKind}-rule`, { from: this.form.from, levels: this.form.levels.map(({ name, to, color, count }, i) => ({ name, from: this.start(i), to: to === '' ? null : to, color, count })) });
        this.$refs.rule.close();
        await this.fetch();
        return message;
      });
    },
    /** Từ phút của mức i: mức đầu tự nhập, mức sau nối tiếp mức trước. */
    start(i) { return i === 0 ? this.form.levels[0].from : +this.form.levels[i - 1].to + 1; },
    addLevel() {
      const list = this.form.levels;
      const end = list.at(-1);
      if (end.to === '') end.to = +this.start(list.length - 1) + 4;
      const color = Object.keys(this.rule.colors).find((c) => !list.some((l) => l.color === c)) ?? 'xam';
      list.push({ key: Date.now(), name: '', from: '', to: '', color, count: 'heavy' });
    },
    /** Bỏ mức đầu thì mức sau lùi lên thay; bỏ mức cuối thì mức trước thành mức cuối. */
    removeLevel(i) {
      const list = this.form.levels;
      if (i === 0) list[1].from = list[0].from;
      list.splice(i, 1);
      list.at(-1).to = '';
    },
    span: (l) => (l.to === null ? `từ ${l.from} phút` : l.to === l.from ? `${l.from} phút` : `${l.from}–${l.to} phút`),
    pick(key) { [, this.f.from, this.f.to] = this.RANGES[key]; return this.load(); },
    picked(key) { const [, from, to] = this.RANGES[key]; return this.data?.from === from && this.data.to === to; },
    /** Đổi cách xem hoặc bộ lọc: về trang đầu và nhớ trên thanh địa chỉ. */
    shown() {
      this.pageNo = {};
      remember('tre_som', { ...this.f, kind: this.kind, level: this.level, mode: this.mode === 'each' ? 'each' : '' });
    },
    show(mode) { this.mode = mode; this.person = null; this.shown(); },
    open(p) { this.person = p; this.mode = 'each'; this.shown(); },
    /** Mức để trống là các lần bị tính lỗi; all gồm cả lần bỏ qua, được miễn và chưa kết luận. */
    get faults() {
      return this.all.filter((x) => (!this.kind || x.kind === this.kind) && (this.level === 'all' || (this.level ? x.label === this.level : counted(x.level))));
    },
    get each() {
      return this.faults.filter((x) => !this.person || x.employee_id === this.person.employee_id).sort((a, b) => b.date.localeCompare(a.date) || a.name.localeCompare(b.name, 'vi') || a.session.localeCompare(b.session));
    },
    /** Mỗi người một dòng, nhiều lần nhất lên đầu. */
    get people() {
      const list = new Map();
      for (const x of this.faults) {
        const p = list.get(x.employee_id) ?? { employee_id: x.employee_id, code: x.code, name: x.name, group: x.group, late: 0, late_minutes: 0, early: 0, early_minutes: 0, labels: {}, total: 0 };
        p[x.kind]++;
        p[`${x.kind}_minutes`] += x.minutes;
        const label = (p.labels[`${x.kind}-${x.label}`] ??= { name: x.label, color: x.color, n: 0 });
        label.n++;
        p.total++;
        list.set(x.employee_id, p);
      }
      return [...list.values()].sort((a, b) => b.total - a.total || b.late_minutes + b.early_minutes - a.late_minutes - a.early_minutes || a.name.localeCompare(b.name, 'vi'));
    },
    summary() {
      const of = (kind) => this.faults.filter((x) => x.kind === kind);
      const sum = (list) => list.reduce((n, x) => n + x.minutes, 0);
      const parts = Object.entries({ late: 'lần đi trễ', early: 'lần về sớm' }).filter(([kind]) => !this.kind || kind === this.kind).map(([kind, text]) => `${of(kind).length} ${text} (${sum(of(kind))} phút)`);
      return `${this.people.length} người: ${parts.join(', ')}.`;
    },
    unknown() { return this.all.filter((x) => x.level === 'unknown').length; },
    /** Tên các mức để lọc: mức đang cài, rồi những mức khác có trong khoảng đang xem. */
    labels() { return [...new Set([...Object.values(this.rules ?? {}).flatMap((r) => r.today.map((l) => l.name)), ...Object.values(LEVELS), ...this.all.map((x) => x.label), ...(this.level && this.level !== 'all' ? [this.level] : [])])]; },
    weekday: (date) => ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'][new Date(`${date}T00:00:00`).getDay()],
  });
}
