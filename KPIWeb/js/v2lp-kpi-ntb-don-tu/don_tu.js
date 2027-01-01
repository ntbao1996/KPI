function view() {
  const empty = () => ({ kind: 'leave', leave_type: 'off', date: '', ends_on: '', session: 'am', fault: 'late', source: '', from: '', to: '', reason: '' });
  // Chỉ gửi các ô thuộc loại đơn đang chọn.
  const FIELDS = { leave: ['leave_type', 'session'], comp: ['session'], overtime: ['from', 'to'], holiday: [], punch: ['from'], exempt: ['session', 'fault'] };
  const STATUS = { ok: 'đủ lượt', missing: 'thiếu lượt', absent: 'vắng', holiday: 'nghỉ lễ', pending: 'chưa hết giờ', leave: 'nghỉ' };
  return page({
    view: ['mine', 'todo', 'all'].includes(param('view')) ? param('view') : 'mine', f: { month: param('month'), q: param('q') },
    data: null, opt: null, detail: null, note: '', form: { employee_id: '', ...empty() },
    ACTIONS: { approve: 'Duyệt', reject: 'Từ chối', withdraw: 'Rút đơn', cancel: 'Hủy đơn' },
    HINTS: {
      leave: 'Nghỉ tuần phải gửi trước khi buổi nghỉ bắt đầu và chỉ qua một cấp duyệt. Các loại nghỉ khác gửi sau vẫn được nhưng sẽ ghi là đăng ký sau, và nghỉ được nhiều ngày trong một đơn (không tính ngày lễ).',
      comp: 'Dùng trong đúng tháng của ca được bù (ca trực tính theo ngày ra trực) và phải gửi trước khi buổi nghỉ bắt đầu.',
      overtime: 'Công nhận đúng số phút khai nằm trong giờ chấm. Phần trùng lịch hoặc trùng ca trực không được tính.',
      holiday: 'Giờ làm ngày lễ được ghi vào cột Làm thêm ngày lễ. Muốn nghỉ bù thì chọn loại đơn Nghỉ bù.',
      punch: 'Mỗi đơn bổ sung một lượt. Ra trực buổi sáng thì chọn ngày của buổi sáng đó.',
      exempt: 'Bảng công vẫn hiện số phút trễ, sớm nhưng không đếm lỗi.',
    },
    init() { this.run(async () => { await this.load(); await this.loadOptions(); }); },
    /** Mục Tất cả đơn cần quyền xem đơn của mọi người. */
    get views() { return [['mine', 'Đơn của tôi'], ['todo', 'Chờ tôi duyệt'], ...(this.can('requests.view') ? [['all', 'Tất cả đơn']] : [])]; },
    /** Phép, chế độ, không lương nghỉ được nhiều ngày trong một đơn. */
    get manyDays() { return this.form.kind === 'leave' && this.form.leave_type !== 'off'; },
    get sources() {
      return (this.opt?.sources ?? []).filter((s) => s.earned > s.used)
        .map((s) => ({ key: `${s.type} ${s.date}`, text: `${s.label} ${dmy(s.date)}, còn ${s.earned - s.used} buổi` }));
    },
    show(view) { this.view = view; this.detail = null; return this.reload(); },
    reload() { this.pageNo.list = 1; return this.run(() => this.load()); },
    async load() {
      this.data = await api('GET', '/requests' + query({ view: this.view, ...this.f }));
      this.f = { month: this.data.month, q: this.data.q };
      remember('don_tu', { view: this.view, ...this.f });
    },
    async loadOptions() {
      const month = (this.form.date || '').slice(0, 7);
      this.opt = await api('GET', '/requests/options' + query({ ...(month ? { month } : {}), ...(this.form.employee_id ? { employee_id: this.form.employee_id } : {}) }));
      this.form.employee_id = this.opt.employee_id ?? '';
    },
    /** Đổi người hoặc đổi tháng thì số buổi nghỉ bù đổi theo. */
    refresh() { this.form.source = ''; return this.run(() => this.loadOptions()); },
    open(r) {
      return this.run(async () => {
        this.detail = await api('GET', `/requests/${r.id}`);
        this.note = '';
        this.$nextTick(() => this.$refs.detail.scrollIntoView({ block: 'nearest' }));
      });
    },
    decide(r, decision, note = '') {
      return this.run(async () => {
        const { message } = await api('POST', `/requests/${r.id}/decide`, { decision, note });
        this.detail = null;
        await this.load();
        await this.loadOptions();
        return message;
      });
    },
    send() {
      return this.run(async () => {
        const { kind, date, reason, source, employee_id } = this.form;
        const [source_type, source_date] = source.split(' ');
        const body = { kind, date, reason, employee_id, ...Object.fromEntries(FIELDS[kind].map((k) => [k, this.form[k]])), ...(kind === 'comp' ? { source_type, source_date } : {}) };
        if (this.manyDays && this.form.ends_on) Object.assign(body, { ends_on: this.form.ends_on, session: null });
        const { message } = await api('POST', '/requests', body);
        this.form = { ...empty(), employee_id, kind };
        this.f.month = date.slice(0, 7);
        await this.load();
        await this.loadOptions();
        return message;
      });
    },
    /** Ngày công của hôm đó, tính thử như đơn đã được duyệt. */
    facts() {
      const d = this.detail.day;
      if (!d) return [];
      return [
        ['Lượt chấm', d.punches.join('  ') || 'không có'],
        ...Object.entries(d.sessions).map(([key, s]) => [
          `Buổi ${key === 'am' ? 'sáng' : 'chiều'} ${s.from}–${s.to}`,
          [s.leave === 'comp_unearned' ? 'nghỉ bù nhưng chưa làm ca được bù' : STATUS[s.status], s.late && `trễ ${s.late} phút`, s.early && `về sớm ${s.early} phút`].filter(Boolean).join(', '),
        ]),
        ...(d.duty ? [['Ca trực', `${d.duty.in ?? '?'}–${d.duty.out ?? '?'}, ${STATUS[d.duty.status]}`]] : []),
        ...(d.overtime ? [['Làm thêm', `khai ${d.overtime.declared.join(', ')}, được công nhận ${d.overtime.minutes} phút`]] : []),
        ...(d.review.length ? [['Lượt chưa rõ', d.review.join(', ')]] : []),
        ['Giờ công nếu đơn được duyệt', String(Math.round((d.work_minutes / 60) * 100) / 100)],
      ];
    },
  });
}
