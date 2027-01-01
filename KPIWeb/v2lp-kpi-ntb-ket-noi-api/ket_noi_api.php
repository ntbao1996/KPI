<p class="muted">Dùng để tải danh mục khoa phòng và danh mục nhân viên từ hệ thống khác. Phần mềm đăng nhập để lấy token, rồi dùng token gọi từng địa chỉ. Tải ở trang Nhân viên và trang Khoa/phòng.</p>
<template x-if="form">
  <div>
    <p class="msg warn" x-show="insecure">Địa chỉ dùng http:// nên mật khẩu đi qua mạng không được mã hóa. Nếu API có https:// thì nên dùng.</p>
    <p class="msg error" x-show="lastError" x-text="`Lần gọi gần nhất bị lỗi. ${lastError}`"></p>
    <p class="muted" x-show="form.last_run_at" x-text="`Gọi được gần nhất lúc ${hms(form.last_run_at)} ${dmy(form.last_run_at)}.`"></p>
    <form @submit.prevent="save()" @input="changed = true" @change="changed = true">
      <h2>Đăng nhập</h2>
      <div class="grid">
        <label>Địa chỉ đăng nhập<input type="url" x-model="form.login_url" required maxlength="500" placeholder="https://…/login"></label>
        <label>Tài khoản<input x-model="form.username" required maxlength="150" autocomplete="off" autocapitalize="none"></label>
        <label>Mật khẩu<input type="password" x-model="form.password" maxlength="255" autocomplete="new-password" :required="!saved" :placeholder="saved ? 'giữ nguyên' : ''"></label>
        <label>Tên trường tài khoản<input x-model="form.username_field" required maxlength="50" autocapitalize="none"></label>
        <label>Tên trường mật khẩu<input x-model="form.password_field" required maxlength="50" autocapitalize="none"></label>
        <label>Kiểu gửi<select x-model="form.login_format"><option value="json">JSON</option><option value="form">Form</option></select></label>
      </div>
      <h2>Token</h2>
      <div class="grid">
        <label>Vị trí token trong kết quả, ví dụ data.token<input x-model="form.token_path" required maxlength="100" autocapitalize="none"></label>
        <label>Header gửi token<input x-model="form.token_header" required maxlength="50"></label>
        <label>Chữ đứng trước token<input x-model="form.token_prefix" maxlength="20" placeholder="để trống nếu không có"></label>
      </div>
      <h2>Danh mục khoa phòng</h2>
      <div class="grid">
        <label>Địa chỉ khoa phòng<input type="url" x-model="form.department_url" maxlength="500" placeholder="để trống nếu chưa có"></label>
        <label>Cách gọi<select x-model="form.department_method"><option>GET</option><option>POST</option></select></label>
        <label>Vị trí danh sách trong kết quả<input x-model="form.department_path" maxlength="100" placeholder="để trống thì tự tìm" autocapitalize="none"></label>
      </div>
      <h2>Danh mục nhân viên</h2>
      <div class="grid">
        <label>Địa chỉ nhân viên<input type="url" x-model="form.list_url" required maxlength="500" placeholder="https://…/nhanvien"></label>
        <label>Cách gọi<select x-model="form.list_method"><option>GET</option><option>POST</option></select></label>
        <label>Vị trí danh sách trong kết quả<input x-model="form.list_path" maxlength="100" placeholder="để trống thì tự tìm" autocapitalize="none"></label>
      </div>
      <h2>Chung</h2>
      <div class="grid">
        <label>Chờ tối đa mỗi lần gọi (giây)<input type="number" x-model="form.timeout" required min="5" max="60"></label>
        <label>Trạng thái<select x-model="form.active"><option value="1">Bật</option><option value="0">Tắt</option></select></label>
      </div>
      <p>
        <button :disabled="busy">Lưu</button>
        <button type="button" class="alt" :disabled="busy || !saved || changed" @click="test()">Thử kết nối</button>
        <span class="muted" x-show="changed || !saved">Lưu trước rồi mới thử được.</span>
      </p>
    </form>
  </div>
</template>
