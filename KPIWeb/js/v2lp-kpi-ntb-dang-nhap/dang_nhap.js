/** Chưa đăng nhập thì hiện form đăng nhập, đã đăng nhập thì hiện form đổi mật khẩu. */
function view() {
  const apiHost = new URL(API_URL).hostname;
  // Chỉ quay lại trang trong web này.
  const back = () => { location.href = param('next') ? '?' + param('next') : pageUrl({ page: 'bang_cong' }); };
  return page({
    mode: '', f: { username: '', password: '' }, p: { current_password: '', password: '', password_confirmation: '' },
    async init() {
      const user = await whoami;
      this.mode = user ? 'change' : 'login';
      if (user) this.title = 'Đổi mật khẩu';
      // Khác tên máy thì trình duyệt không gửi cookie đăng nhập.
      if (location.hostname !== apiHost) this.errors = [`Mở web bằng địa chỉ ${apiHost} thay cho ${location.hostname}, nếu không sẽ không đăng nhập được.`];
    },
    login() {
      return this.run(async () => {
        const user = await api('POST', '/auth/login', this.f);
        if (!user.must_change_password) return back();
        this.account = user;
        this.p.current_password = this.f.password;
        this.title = 'Đổi mật khẩu';
        this.mode = 'change';
      });
    },
    change() {
      return this.run(async () => {
        await api('PUT', '/auth/password', this.p);
        back();
      });
    },
  });
}
