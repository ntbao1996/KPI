function view() {
  const DUTY = { normal: 'Thường', surgery: 'Ngày mổ', sunday: 'Chủ nhật', holiday: 'Ngày lễ' };
  const WEEKDAYS = ['', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
  return page({
    month: param('month'), data: null, plan: null, groups: null, surgery: null, file: null, day: '', show: param('xem') === 'ngay' ? 'ngay' : 'bang', DUTY, WEEKDAYS,
    init() { this.run(() => this.load()); },
    async load() {
      const data = await api('GET', '/calendar' + query({ month: this.month }));
      // Ô chọn mổ dùng chuỗi: '' chưa đánh dấu, '1' có mổ, '0' không mổ.
      data.days.forEach((d) => Object.assign(d, { surgery: d.has_surgery === null ? '' : String(+d.has_surgery), note: d.note ?? '', add: '', role: this.data?.days.find((o) => o.date === d.date)?.role ?? 'nurse' }));
      data.today = new Date().toLocaleDateString('sv');
      this.data = data;
      this.month = data.month;
      this.keep();
    },
    keep() { remember('lich_truc', { month: this.month, xem: this.show === 'ngay' ? 'ngay' : '' }); },
    setShow(show) {
      this.show = show;
      this.keep();
    },
    /** Lùi hoặc tới n tháng. */
    move(n) {
      const [year, month] = this.data.month.split('-').map(Number);
      const at = new Date(Date.UTC(year, month - 1 + n, 1));
      this.month = at.toISOString().slice(0, 7);
      return this.run(() => this.load());
    },
    of: (d, role) => d.duties.filter((p) => p.role === role),
    /** Loại trực đã xếp ít nhất một đêm; loại chưa xếp gì và trực khoa thì không tô từng ô. */
    started(role) { return role !== 'ward' && this.data.days.some((d) => this.of(d, role).length); },
    /** Cột loại trực cần hiện: trực khoa chỉ hiện ở tháng có xếp. */
    usedRoles() { return Object.entries(this.data.roles).filter(([role]) => role !== 'ward' || this.data.days.some((d) => this.of(d, role).length)); },
    /** Những gì còn thiếu của tháng. */
    missing() {
      const { days, roles } = this.data;
      if (!days.some((d) => d.duties.length)) return ['Tháng này chưa có ca trực nào. Bấm Tạo tự động hoặc Nạp lịch để xếp cả tháng.'];
      // Trực khoa không phải đêm nào cũng có.
      const nights = Object.entries(roles).filter(([role]) => role !== 'ward').map(([role, label]) => [label, days.filter((d) => !this.of(d, role).length).length]).filter(([, n]) => n);
      const unmarked = days.filter((d) => d.surgery === '').length;
      return [
        ...(nights.length ? [`Chưa có người trực: ${nights.map(([label, n]) => `${label} ${n === days.length ? 'cả tháng' : `${n} đêm`}`).join(', ')}.`] : []),
        ...(unmarked ? [`Chưa ghi có mổ hay không mổ: ${unmarked} ngày.`] : []),
      ];
    },
    async openDay(date) {
      if (this.busy) return;
      this.errors = [];
      this.day = date;
      await this.$nextTick();
      this.$refs.day.showModal();
    },
    moveDay(n) {
      this.errors = [];
      this.day = this.data.days[this.data.days.findIndex((d) => d.date === this.day) + n].date;
    },
    sheetTitle() {
      const { days } = this.data;
      return `LỊCH TRỰC THÁNG ${dmy(days[0].date).slice(3)} (${dmy(days[0].date)} - ${dmy(days.at(-1).date)})`;
    },
    print() { window.print(); },
    /** blank: file mẫu để điền. */
    download(blank) { location.href = API_URL + '/duties/export' + query({ month: this.data.month, ...(blank ? { blank: 1 } : {}) }); },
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
    async openImport() {
      this.errors = [];
      this.file = { month: this.data.month, days: null, image: '' };
      await this.$nextTick();
      this.$refs.import.showModal();
    },
    /** Gửi file lên đọc thử; chỗ không chắc mở sẵn ô chọn. */
    readFile(input) {
      const [picked] = input.files;
      if (!picked) return;
      return this.run(async () => {
        Object.assign(this.file, { days: null, image: '' });
        const form = new FormData();
        form.append('file', picked);
        form.append('month', this.file.month);
        try {
          const { days, notes, filled } = await api('POST', '/duties/import/preview', form);
          days.forEach((d) => {
            const list = Object.values(d.roles).flat();
            list.forEach((p) => Object.assign(p, { employee_id: p.employee_id ?? '', edit: !p.sure }));
            d.touched = list.some((p) => !p.sure);
          });
          const image = picked.type.startsWith('image/') ? await this.dataUrl(picked) : '';
          Object.assign(this.file, { image, notes, filled, only: false, replace: false, roles: Object.keys(this.data.roles).filter((role) => days.some((d) => d.roles[role])), days });
        } finally {
          input.value = '';
        }
      });
    },
    dataUrl: (blob) => new Promise((done) => {
      const reader = new FileReader();
      reader.onload = () => done(reader.result);
      reader.onerror = () => done('');
      reader.readAsDataURL(blob);
    }),
    people() { return this.file.days.flatMap((d) => Object.entries(d.roles).flatMap(([role, list]) => list.map((p) => ({ date: d.date, role, p })))); },
    unsure() { return this.people().filter(({ p }) => !p.sure); },
    chosen() { return this.file?.days ? this.people().filter(({ p }) => p.employee_id) : []; },
    personName(id) { return this.data.people.find((e) => e.id === +id)?.name ?? ''; },
    /** Chọn xong một chỗ thì các chỗ còn trống ghi cùng chữ, cùng loại trực cũng nhận người đó. */
    choose(role, p) {
      p.sure = p.employee_id !== '';
      if (!p.sure || !p.text) return;
      this.people().filter((o) => o.role === role && !o.p.sure && !o.p.employee_id && fold(o.p.text) === fold(p.text)).forEach((o) => Object.assign(o.p, { employee_id: p.employee_id, sure: true }));
    },
    saveImport() {
      const { month, replace, filled } = this.file;
      if (replace && !confirm(`Thay người trực đã có ở ${filled} ô bằng người trong file?`)) return;
      return this.run(async () => {
        const duties = this.chosen().map(({ date, role, p }) => ({ date, role, employee_id: +p.employee_id }));
        const { message } = await api('POST', '/duties/import', { month, replace, duties });
        this.$refs.import.close();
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
    /** Người trực được đêm đó: còn làm, hoặc ngày làm cuối cùng sau ngày đó. kept là người đang chọn. */
    able(date, kept = '') { return this.data.people.filter((p) => p.id === +kept || !p.left || p.left > date); },
    /** Người chọn được ở một ô nhóm, không gồm người nghỉ việc. Điều dưỡng: chỉ điều dưỡng, y sĩ chưa ở nhóm nào; kept là người đang ở ô đó. */
    choices(kept = '') {
      if (this.groups.role !== 'nurse') return this.data.people.filter((p) => p.id === +kept || !p.left);
      const taken = new Set(this.groups.list.flatMap((g) => g.ids).map(Number));
      return this.data.people.filter((p) => p.id === +kept || (!p.left && p.nurse && !taken.has(p.id)));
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
