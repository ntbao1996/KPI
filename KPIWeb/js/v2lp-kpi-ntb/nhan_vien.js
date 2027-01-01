function view() {
  const mode = ['map', 'file', 'code'].includes(param('mode')) ? param('mode') : 'list';
  return page({
    f: { q: mode === 'list' ? param('q') : '', dept: param('dept'), show: param('show') }, data: null,
    mode, m: { group: param('group'), q: mode === 'map' ? param('q') : '' }, map: null, picked: [], chosen: [],
    staff: null, staffPeople: {}, staffFields: [], apiId: '',
    maker: null, deviceId: '', c: { q: '', dept: '' }, making: [], typed: {}, codeTab: 'new', review: [], results: null, onDevice: null, d: { q: '', show: '' },
    CODE_SHOWS: { '': 'Tất cả trên máy', ready: 'Đã ghép nhân viên', unknown: 'Chưa biết của ai', waiting: 'Chờ lấy vân tay', missing: 'Không còn trên máy' },
    CODE_TAGS: { ready: 'Dùng được', unknown: 'Chưa biết của ai', waiting: 'Chờ lấy vân tay', missing: 'Không còn trên máy' },
    CODE_RESULTS: { added: 'Máy đã nhận', exists: 'Mã đã có người dùng trên máy, không ghi', failed: 'Máy không nhận' },
    FIELDS: { name: 'Tên', position: 'Chức vụ', gender: 'Giới tính', birthday: 'Ngày sinh', phone: 'Điện thoại', email: 'Email', job_title: 'Chức danh nghề nghiệp', department: 'Khoa phòng' },
    STATUS: { name: 'Trùng tên, xem có đúng người không', many: 'Có nhiều người cùng tên, hãy chọn', unknown: 'Không có ai cùng tên trên web' },
    HINTS: {
      suggested: 'Cùng họ tên với một nhân viên. Xem có đúng người không rồi mới xác nhận.',
      codes: 'Mã tải từ máy chấm công. Chọn nhân viên dùng mã này, hoặc thêm thành nhân viên mới nếu chưa có trong danh sách.',
      no_code: 'Những người này chưa tính công được vì chưa biết mã trên máy.',
      external: 'Ghép với nhân viên đang có, thêm thành nhân viên mới, hoặc bấm Bỏ qua nếu không chấm công. Người trùng tên hoặc bị khóa không được gợi ý.',
      linked: 'Chỗ khác nhau chỉ đổi khi bạn chọn; không có gì tự ghi đè.',
      ignored: 'Tài khoản không phải người chấm công, ví dụ tài khoản quản trị hay tài khoản dùng chung.',
    },
    init() {
      // Lọc ngay trên trang. Người bị lọc ra thì bỏ chọn, để không xóa nhầm người không nhìn thấy.
      this.$watch('f', () => {
        if (!this.data) return;
        this.pageNo.list = 1;
        const ids = this.rows.map((e) => e.id);
        this.chosen = this.chosen.filter((id) => ids.includes(id));
        remember('nhan_vien', this.f);
      });
      // Mở thẳng phần không có quyền thì về danh sách.
      const need = { file: 'employees.import', map: 'employees.link', code: 'employees.device' }[this.mode];
      this.$watch('c', () => {
        this.pageNo.code = 1;
        const ids = this.makeRows.map((p) => p.id);
        this.making = this.making.filter((id) => ids.includes(id));
      });
      this.$watch('d', () => { this.pageNo.device = 1; });
      let user;
      this.run(async () => { user = await whoami; }).then(() => this.show(!need || allowed(user, need) ? this.mode : 'list'));
    },
    get rows() {
      const q = fold(this.f.q.trim());
      const missing = { no_code: 'code', no_staff_code: 'staff_code', no_schedule: 'has_schedule', no_email: 'email' }[this.f.show];
      const left = { working: false, left: true }[this.f.show];
      return this.data.employees.filter((e) => (!q || [e.name, e.code, e.staff_code, e.email].some((v) => fold(v).includes(q))) && (!this.f.dept || e.department === this.f.dept) && (!missing || !e[missing]) && (left === undefined || e.left === left));
    },
    /** Khoa phòng đang có người, kèm số người. */
    get departments() {
      const counts = {};
      for (const e of this.data.employees) if (e.department) counts[e.department] = (counts[e.department] ?? 0) + 1;
      return Object.entries(counts).sort(([a], [b]) => a.localeCompare(b, 'vi'));
    },
    show(mode) {
      this.mode = mode;
      if (mode === 'file') {
        return this.run(async () => {
          this.data ??= await api('GET', '/employees');
          remember('nhan_vien', { mode });
        });
      }
      if (mode === 'code') return this.run(() => this.fetchMaker());
      return mode === 'map' ? this.loadMap(this.m.group) : this.load();
    },
    load() {
      return this.run(() => this.fetchList());
    },
    async fetchList() {
      this.data = await api('GET', '/employees');
      this.chosen = [];
      remember('nhan_vien', this.f);
    },
    deleteChosen() {
      const people = this.data.employees.filter((e) => this.chosen.includes(e.id));
      const scheduled = people.filter((e) => e.has_schedule).length;
      const names = people.slice(0, 10).map((e) => `- ${e.name || '(không tên)'}${e.code ? ` (mã ${e.code})` : ''}`).join('\n') + (people.length > 10 ? `\n- và ${people.length - 10} người khác` : '');
      if (!confirm(`Xóa hẳn ${people.length} nhân viên?\n${names}\n\n${scheduled ? `${scheduled} người có lịch làm việc, lịch cũng bị xóa. ` : ''}Lượt chấm trên máy được giữ. Không lấy lại được trên web.`)) return;
      return this.run(async () => {
        const { message } = await api('POST', '/employees/delete', { ids: people.map((e) => e.id), with_schedules: scheduled > 0 });
        await this.fetchList();
        return message;
      });
    },

    template(path) { location.href = API_URL + path + '/template'; },

    // Nạp file nhân sự hoặc tải từ API: xem trước, chọn, rồi gửi lại để lưu.
    /** from: import (file đang chọn) hoặc fetch (API). */
    previewStaff(from) {
      return this.run(async () => {
        this.staff = null;
        const staff = await api('POST', `/employees/${from}`, from === 'import' ? new FormData(this.$refs.staff) : { api_id: this.apiId });
        this.staffPeople = Object.fromEntries(staff.rows.filter((r) => r.status !== 'known').map((r) => [r.staff_code, String(r.employee_id ?? '')]));
        this.staffFields = [];
        this.pageNo.staff = 1;
        this.staff = { ...staff, from, apiId: this.apiId };
      });
    },
    /** Người trong danh sách nạp mà web không có ai cùng tên. */
    get staffNew() { return (this.staff?.rows ?? []).filter((r) => r.status === 'unknown'); },
    get staffDiffers() { return (this.staff?.rows ?? []).some((r) => Object.keys(r.differences).length); },
    get staffTotal() { return (this.staff?.rows ?? []).filter((r) => r.status === 'known').length + Object.values(this.staffPeople).filter(Boolean).length; },
    get allNew() { return this.staffNew.every((r) => this.staffPeople[r.staff_code] === 'new'); },
    addAllNew() {
      const value = this.allNew ? '' : 'new';
      for (const r of this.staffNew) this.staffPeople[r.staff_code] = value;
    },
    get staffSummary() {
      const count = (status) => this.staff.rows.filter((r) => r.status === status).length;
      return `${this.staff.rows.length} người trong danh sách: ${count('known')} trùng mã nhân viên, ${count('name')} trùng tên, ${count('many') + count('unknown')} cần bạn chọn.`
        + (this.staff.invalid ? ` ${this.staff.invalid} ô điện thoại, email hoặc ngày sinh không hợp lệ nên để trống.` : '')
        + (this.staff.skipped ? ` Bỏ qua ${this.staff.skipped} dòng thiếu mã hoặc tên.` : '');
    },
    shown: (field, value) => (field === 'birthday' ? dmy(value) : { male: 'Nam', female: 'Nữ' }[value] ?? value),
    saveStaff() {
      const people = Object.fromEntries(Object.entries(this.staffPeople).filter(([, id]) => id));
      const added = Object.values(people).filter((id) => id === 'new').length;
      if (!confirm(`Lưu ${this.staffTotal} người${added ? `, trong đó thêm mới ${added}` : ''}?`)) return;
      return this.run(async () => {
        const overwrite = {};
        for (const pick of this.staffFields) {
          const [code, field] = pick.split(' ');
          (overwrite[code] ??= []).push(field);
        }
        const form = this.staff.from === 'import' ? new FormData(this.$refs.staff) : new FormData();
        if (this.staff.from === 'fetch') form.append('api_id', this.staff.apiId);
        form.append('choices', JSON.stringify({ people, overwrite }));
        const { message } = await api('POST', `/employees/${this.staff.from}`, form);
        this.staff = null;
        this.$refs.staff.reset();
        return message;
      });
    },

    // Tạo mã mới: chọn người, gửi mã và tên lên máy, máy nhận thì mới gắn mã trên web.
    async fetchMaker() {
      this.maker = await api('GET', '/employees/device-codes');
      this.making = [];
      this.typed = {};
      if (!this.maker.devices.some((x) => x.id == this.deviceId)) this.deviceId = String(this.maker.devices[0]?.id ?? '');
      remember('nhan_vien', { mode: 'code' });
    },
    get makeRows() {
      const q = fold(this.c.q.trim());
      return this.maker.people.filter((p) => [p.name, p.staff_code].some((v) => fold(v).includes(q)) && (!this.c.dept || p.department === this.c.dept));
    },
    get makeDepartments() { return [...new Set(this.maker.people.map((p) => p.department).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'vi')); },
    /** Mã của từng người đang chọn: mã tự gõ, còn lại lấy lần lượt từ số tiếp theo. */
    get newCodes() {
      const codes = {};
      const typed = this.making.map((id) => this.typed[id]).filter(Boolean);
      let next = this.maker.next;
      for (const { id } of this.maker.people) {
        if (!this.making.includes(id)) continue;
        while (typed.includes(String(next))) next++;
        codes[id] = this.typed[id] || String(next++);
      }
      return codes;
    },
    get deviceName() { return this.maker.devices.find((x) => x.id == this.deviceId)?.name ?? ''; },
    /** Xem lại danh sách trong hộp thoại rồi mới gửi. */
    reviewCodes() {
      const codes = this.newCodes;
      this.errors = [];
      this.results = null;
      this.review = this.maker.people.filter((p) => codes[p.id]).map((p) => ({ id: p.id, code: codes[p.id], name: p.name, device_name: p.device_name }));
      this.$refs.codes.showModal();
    },
    sendCodes() {
      if (this.results) return;
      return this.run(async () => {
        const { results } = await api('POST', `/employees/device-codes/${this.deviceId}`, { people: this.review.map((p) => ({ employee_id: p.id, code: p.code })) });
        this.results = results;
        this.onDevice = null;
        await this.fetchMaker();
      });
    },
    readDevice() {
      return this.run(async () => {
        this.onDevice = null;
        const data = await api('GET', `/employees/device-codes/${this.deviceId}`);
        for (const r of data.rows) r.show = r.status === 'ready' && !r.employee ? 'unknown' : r.status;
        this.pageNo.device = 1;
        this.onDevice = data;
      });
    },
    get deviceRows() {
      const q = fold(this.d.q.trim());
      return (this.onDevice?.rows ?? []).filter((r) => [r.code, r.name, r.employee].some((v) => fold(v).includes(q)) && this.hasShow(r, this.d.show));
    },
    /** Mã web còn giữ mà máy không có thì chỉ hiện khi chọn riêng. */
    hasShow: (r, show) => (show ? r.show === show : r.show !== 'missing'),
    codeCount(show) { return (this.onDevice?.rows ?? []).filter((r) => this.hasShow(r, show)).length; },

    loadMap(group) { this.pageNo.map = 1; return this.run(() => this.fetchMap(group)); },
    async fetchMap(group) {
      this.map = await api('GET', '/employee-links' + query({ group: group ?? '', q: this.m.q }));
      this.m = { group: this.map.group, q: this.map.q };
      this.picked = [];
      remember('nhan_vien', { mode: 'map', ...this.m });
    },
    /** Gửi thay đổi rồi tải lại nhóm đang xem. */
    change(path, body) {
      return this.run(async () => {
        const { message } = await api('POST', '/employee-links' + path, body);
        await this.fetchMap(this.map.group);
        return message;
      });
    },
    importFile() {
      return this.run(async () => {
        const { message, group } = await api('POST', '/employee-links/import', new FormData(this.$refs.file));
        this.$refs.file.reset();
        this.m.q = '';
        await this.fetchMap(group);
        return message;
      });
    },
    get picks() { return ['suggested', 'codes', 'external', 'ignored'].includes(this.map.group); },
    get allPicked() { return this.picked.length === this.map.rows.length; },
    pickAll() { this.picked = this.allPicked ? [] : this.map.rows.map((r) => r.id); },
    link(pairs) { return this.change('', { pairs: pairs.map(([employee_id, person_id]) => ({ employee_id, person_id })) }); },
    linkPicked() { return this.link(this.map.rows.filter((r) => this.picked.includes(r.id)).map((r) => [r.employee.id, r.id])); },
    addPicked() {
      if (confirm(`Thêm ${this.picked.length} người vào danh sách nhân viên?`)) return this.change('/add', { ids: this.picked });
    },
    ignorePicked(ignored) { return this.change('/ignore', { ids: this.picked, ignored }); },
    deletePicked() {
      if (confirm(`Xóa ${this.picked.length} người khỏi danh sách đã nạp? Nạp lại file thì có lại.`)) return this.change('/people/delete', { ids: this.picked });
    },
    deleteAll() {
      if (confirm('Xóa tất cả người đã nạp mà chưa ghép, kể cả người đang ở nhóm gợi ý? Người đã ghép và người không chấm công được giữ.')) return this.change('/people/delete', { all: true });
    },
    choose(r, select) {
      const name = select.selectedOptions[0].text;
      if (select.value && confirm(`${this.rowName(r)} là của ${name}?`)) return this.link([[+select.value, r.id]]);
      select.value = '';
    },
    unlink(r, part) {
      const ask = part === 'code' ? `Gỡ mã ${r.code} khỏi ${r.employee.name}? Người này sẽ không tính công được cho tới khi có mã.` : `Bỏ ghép ${r.employee.name}?`;
      if (confirm(ask)) return this.change(`/${r.id}/delete`, { part });
    },
    apply(r, field) { return this.change(`/${r.id}/apply`, { field }); },
    rowName: (r) => (r.code ? `Mã ${r.code}${r.device_name ? `, ${r.device_name}` : ''}` : r.person?.name ?? r.employee?.name),
    /** Tìm theo tên gọi, vì họ tên đầy đủ đã không khớp. */
    find(employee) { this.m.q = employee.name.trim().split(/\s+/).at(-1); return this.loadMap('codes'); },
    about: (p) => [p.username, p.staff_code && `mã NV ${p.staff_code}`, p.position, p.department_code && `khoa ${p.department_code}`].filter(Boolean).join(', '),
  });
}
