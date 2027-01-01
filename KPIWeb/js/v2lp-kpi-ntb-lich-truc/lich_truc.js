function view() {
  const DUTY = { normal: 'Thường', surgery: 'Ngày mổ', sunday: 'Chủ nhật', holiday: 'Ngày lễ' };
  const WEEKDAYS = ['', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
  return page({
    month: param('month'), data: null, plan: null, groups: null, surgery: null, DUTY, WEEKDAYS,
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
    async openSurgery() {
      this.errors = [];
      this.surgery = [...this.data.surgery_weekdays];
      await this.$nextTick();
      this.$refs.surgery.showModal();
    },
    saveSurgery() {
      return this.run(async () => {
        const { message } = await api('PUT', '/surgery-weekdays', { weekdays: this.surgery });
        this.$refs.surgery.close();
        await this.load();
        return message;
      });
    },
    fetchPlan() { return api('GET', '/duties/plan' + query({ month: this.data.month })); },
    createAuto() {
      const month = this.data.month;
      if (!confirm(`Tạo lịch trực tháng ${month.split('-').reverse().join('/')} theo vòng của từng loại và ghi Có mổ, Không mổ theo lịch mổ trong tuần? Ngày đã có người trực hoặc đã đánh dấu mổ thì giữ nguyên.`)) return;
      return this.run(async () => {
        const { message } = await api('POST', '/duties/month', { month, mode: 'auto' });
        await this.load();
        return message;
      });
    },
    openPlan() {
      return this.run(async () => {
        const { roles, previous } = await this.fetchPlan();
        this.plan = { month: this.data.month, replace: false, roles, previous, starts: Object.fromEntries(Object.entries(roles).map(([role, r]) => [role, r.start === null ? '' : String(r.start)])) };
        await this.$nextTick();
        this.$refs.plan.showModal();
      });
    },
    createMonth(mode) {
      const { month, replace, starts } = this.plan;
      if (replace && !confirm('Xóa các ca trực đã xếp từ hôm nay đến cuối tháng rồi tạo lại?')) return;
      return this.run(async () => {
        const body = mode === 'manual' ? { starts: Object.fromEntries(Object.entries(starts).map(([role, n]) => [role, n === '' ? null : n])) } : {};
        const { message } = await api('POST', '/duties/month', { month, mode, replace, ...body });
        this.$refs.plan.close();
        await this.load();
        return message;
      });
    },
    names(ids) { return ids.map((id) => this.data.people.find((p) => p.id === id)?.name ?? 'người đã nghỉ').join(', '); },
    openGroups(role = 'nurse') {
      return this.run(async () => {
        this.groups = { all: (await this.fetchPlan()).roles, role, list: [], saved: '' };
        this.fillGroups(role);
        await this.$nextTick();
        this.$refs.groups.showModal();
      });
    },
    /** Nhóm đã lưu, chưa có thì nhóm gợi ý từ lịch trực đã xếp. */
    fillGroups(role) {
      const { groups, draft } = this.groups.all[role];
      this.groups.role = role;
      this.groups.list = (groups.length ? groups : draft).map((ids, i) => ({ key: `${role}${i}`, ids: [0, 1, 2].map((k) => ids[k] ?? '') }));
      this.groups.kept = this.groupIds();
    },
    groupIds() { return JSON.stringify(this.groups.list.map((g) => g.ids.map(String))); },
    pickRole(role) {
      if (role === this.groups.role || (this.groupIds() !== this.groups.kept && !confirm('Nhóm đang sửa chưa lưu. Bỏ phần vừa sửa?'))) return;
      this.errors = [];
      this.groups.saved = '';
      this.fillGroups(role);
    },
    addGroup() { this.groups.list.push({ key: `moi${Date.now()}`, ids: ['', '', ''] }); },
    saveGroups() {
      return this.run(async () => {
        const { role, list } = this.groups;
        this.groups.saved = '';
        const { message } = await api('PUT', '/duties/groups', { role, groups: list.map((g) => g.ids) });
        this.groups.all = (await this.fetchPlan()).roles;
        this.fillGroups(role);
        this.groups.saved = message;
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
