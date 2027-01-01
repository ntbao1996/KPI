<p class="muted">Người chấm ABC không phải vai trò riêng: ai được ghi là người chấm của một nhân viên thì xem được bảng công của người đó. Nhân viên chưa có tên ở đây thì chưa đăng nhập được, nhưng vẫn được tính công.</p>
<div class="msg warn" x-show="issued" x-cloak role="status">
  Mật khẩu tạm của <strong x-text="issued?.username"></strong>: <code x-text="issued?.temporary_password"></code>. Chỉ hiện một lần, hãy ghi lại rồi đưa cho người dùng.
  <button type="button" class="alt" @click="issued = null" data-icon="duyet">Đã ghi</button>
</div>
<template x-if="data">
  <div>
    <div class="table"><table>
      <thead><tr><th>Tên đăng nhập</th><th>Tên hiển thị</th><th>Vai trò</th><th>Quyền</th><th>Nhân viên</th><th>Trạng thái</th><th></th></tr></thead>
      <tbody>
        <template x-for="a in cut(data.accounts, 'list')" :key="a.id">
          <tr>
            <td x-text="a.username"></td><td x-text="a.name"></td><td x-text="data.roles[a.role]"></td><td x-text="rights(a)"></td><td x-text="a.employee ?? ''"></td>
            <td x-text="a.is_active ? (a.must_change_password ? 'Chưa đổi mật khẩu tạm' : 'Đang dùng') : 'Đã khóa'"></td>
            <td>
              <button class="alt" :disabled="busy" @click="edit(a)" data-icon="sua">Sửa</button>
              <button class="alt" :disabled="busy" x-show="a.username !== account?.username && resetting !== a.id" @click="resetting = a.id" data-icon="khoa_mat_khau" title="Đặt lại mật khẩu, cấp mật khẩu tạm mới">Cấp mật khẩu</button>
              <button :disabled="busy" x-show="resetting === a.id" @click="reset(a)" data-icon="duyet" title="Xác nhận đặt lại mật khẩu">Xác nhận</button>
              <button class="alt" x-show="resetting === a.id" @click="resetting = null" data-icon="dong">Hủy</button>
            </td>
          </tr>
        </template>
      </tbody>
    </table></div>
<?php phan_trang('data.accounts', 'list') ?>
    <h2 x-ref="form" x-text="form.id ? `Sửa tài khoản ${form.username}` : 'Thêm tài khoản'"></h2>
    <form class="row" @submit.prevent="save()">
      <label x-show="!form.id">Tên đăng nhập<input x-model="form.username" :required="!form.id" maxlength="50" autocomplete="off" autocapitalize="none"></label>
      <label>Nhân viên<select x-model="form.employee_id" :required="form.role === 'employee'" @change="fillName()"><option value="">Không gắn</option><template x-for="p in data.people" :key="p.id"><option :value="p.id" :selected="p.id == form.employee_id" x-text="p.name"></option></template></select></label>
      <label>Tên hiển thị<input x-model="form.name" required maxlength="150"></label>
      <label>Vai trò<select x-model="form.role" @change="form.permissions = [...data.templates[form.role]]"><template x-for="[key, label] in Object.entries(data.roles)" :key="key"><option :value="key" :selected="key === form.role" x-text="label"></option></template></select></label>
      <label x-show="form.id">Trạng thái<select x-model="form.active"><option value="1">Đang dùng</option><option value="0">Khóa</option></select></label>
      <div class="rights">
        <p class="muted" x-show="form.role === 'admin'">Quản trị luôn có đủ quyền, kể cả Tài khoản và Kết nối API.</p>
        <div x-show="form.role !== 'admin'">
          <p><strong x-text="`Quyền: ${form.permissions.length}/${total}`"></strong>
            <button type="button" class="alt" @click="form.permissions = [...data.templates[form.role]]" data-icon="lui" title="Tick lại theo mẫu của vai trò đang chọn">Theo vai trò</button>
            <button type="button" class="alt" @click="form.permissions = [...data.templates.admin]" data-icon="chon">Chọn hết</button>
            <button type="button" class="alt" @click="form.permissions = []" data-icon="bo_chon">Bỏ hết</button></p>
          <p class="muted">Ai cũng xem được bảng công và gửi đơn của mình, không cần tick. Người chấm ABC xem và duyệt cấp 1 cho người mình chấm.</p>
          <div class="table"><table><tbody>
            <template x-for="[group, g] in Object.entries(data.permissions)" :key="group">
              <tr><th x-text="g.label"></th><td><template x-for="[action, label] in Object.entries(g.actions)" :key="action"><label><input type="checkbox" x-effect="$el.checked = form.permissions.includes(`${group}.${action}`)" @change="tick(group, action, $el.checked)"><span x-text="label"></span></label></template></td></tr>
            </template>
          </tbody></table></div>
        </div>
      </div>
      <button :disabled="busy" data-icon="luu">Lưu</button>
      <button type="button" class="alt" x-show="form.id" @click="edit(null)" data-icon="dong" title="Không sửa nữa">Hủy</button>
    </form>
  </div>
</template>
