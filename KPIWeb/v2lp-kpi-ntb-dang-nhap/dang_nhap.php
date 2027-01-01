<template x-if="mode === 'login'">
  <form class="row" @submit.prevent="login()">
    <label>Tên đăng nhập<input x-model="f.username" required maxlength="50" autocomplete="username" autocapitalize="none" autofocus></label>
    <label>Mật khẩu<input type="password" x-model="f.password" required autocomplete="current-password"></label>
    <button :disabled="busy" data-icon="vao">Đăng nhập</button>
  </form>
</template>
<p class="muted" x-show="mode === 'login'" x-cloak>Chưa có tài khoản hoặc quên mật khẩu thì liên hệ quản trị.</p>
<template x-if="mode === 'change'">
  <div>
    <p class="msg warn" x-show="account?.must_change_password">Đây là mật khẩu tạm. Đổi mật khẩu để dùng tiếp.</p>
    <form class="row" @submit.prevent="change()">
      <input type="text" :value="account?.username" autocomplete="username" hidden>
      <label>Mật khẩu hiện tại<input type="password" x-model="p.current_password" required autocomplete="current-password"></label>
      <label>Mật khẩu mới (ít nhất 10 ký tự)<input type="password" x-model="p.password" required minlength="10" maxlength="72" autocomplete="new-password"></label>
      <label>Gõ lại mật khẩu mới<input type="password" x-model="p.password_confirmation" required autocomplete="new-password"></label>
      <button :disabled="busy" data-icon="khoa_mat_khau">Đổi mật khẩu</button>
    </form>
  </div>
</template>
