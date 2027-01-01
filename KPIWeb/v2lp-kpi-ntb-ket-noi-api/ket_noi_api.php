<p class="muted">Khai API lấy token trước, rồi khai các API lấy thông tin dùng token đó. Dữ liệu được tải ở trang Nhân viên và trang Khoa phòng, mục Nạp dữ liệu.</p>
<template x-if="list">
  <div>
    <p class="msg warn" x-show="list.some((e) => e.url.startsWith('http://'))">Có địa chỉ dùng http:// nên mật khẩu và token đi qua mạng không được mã hóa. Nếu API có https:// thì nên dùng.</p>
    <div class="table"><table>
      <thead><tr><th>Tên API</th><th>Loại</th><th>Địa chỉ</th><th>Gọi được gần nhất</th><th></th></tr></thead>
      <tbody>
        <template x-for="e in cut(list, 'list')" :key="e.id">
          <tr>
            <td><span x-text="e.name"></span> <span class="muted" x-show="!e.enabled">(đang tắt)</span></td>
            <td><span x-text="TYPES[e.type]"></span><div class="muted" x-show="e.type === 'data'" x-text="`${PROVIDES[e.provides]}, dùng ${nameOf(e.token_endpoint_id)}`"></div></td>
            <td class="url"><span x-text="e.url"></span><div class="muted" x-text="NETWORKS[e.network]"></div></td>
            <td><span x-text="e.last_run_at ? `${dmy(e.last_run_at)} ${hms(e.last_run_at).slice(0, 5)}` : ''"></span><div class="error" x-show="e.last_error" x-text="e.last_error"></div></td>
            <td>
              <button :disabled="busy" @click="test(e)" data-icon="thu" title="Gọi thử API">Thử</button>
              <button class="alt" :disabled="busy" @click="edit(e)" data-icon="sua">Sửa</button>
              <button class="alt" :disabled="busy" @click="remove(e)" data-icon="xoa">Xóa</button>
            </td>
          </tr>
        </template>
        <tr x-show="!list.length"><td colspan="5">Chưa khai API nào.</td></tr>
      </tbody>
    </table></div>
<?php phan_trang('list', 'list') ?>

    <h2 x-text="form.id ? 'Sửa API' : 'Thêm API'"></h2>
    <form @submit.prevent="save()">
      <div class="grid">
        <label>Loại<select x-model="form.type" :disabled="!!form.id"><option value="token">1. Lấy token</option><option value="data">2. Lấy thông tin</option></select></label>
        <label>Tên API<input x-ref="name" x-model="form.name" required maxlength="100"></label>
        <label>Loại địa chỉ<select x-model="form.network"><option value="internal">Nội bộ (trong mạng bệnh viện)</option><option value="online">Online (qua Internet)</option></select></label>
        <label>Địa chỉ<input type="url" x-model="form.url" required maxlength="500" :placeholder="form.network === 'online' ? 'https://…' : 'http://… hoặc https://…'" :pattern="form.network === 'online' ? 'https://.*' : 'https?://.*'" :title="form.network === 'online' ? 'Địa chỉ online phải bắt đầu bằng https://' : ''"></label>
        <template x-if="form.type === 'token'"><label>Tài khoản<input x-model="form.username" required maxlength="150" autocomplete="off" autocapitalize="none"></label></template>
        <template x-if="form.type === 'token'"><label>Mật khẩu<span class="secret" x-data="{ shown: false }" @submit.window="shown = false"><input type="password" :type="shown ? 'text' : 'password'" x-model="form.password" maxlength="255" autocomplete="new-password" :required="!form.id" :placeholder="form.id ? 'giữ nguyên' : ''"><button type="button" class="link" @click="shown = !shown" x-text="shown ? 'Ẩn' : 'Xem'" :data-icon="shown ? 'an' : 'xem'" :title="shown ? 'Ẩn mật khẩu' : 'Xem mật khẩu đang gõ'" data-icon="xem">Xem</button></span></label></template>
        <template x-if="form.type === 'token'"><label>Vị trí token trong kết quả, ví dụ data.token<input x-model="form.token_path" required maxlength="100" autocapitalize="none"></label></template>
        <template x-if="form.type === 'data'"><label>Dùng token của<select x-model="form.token_endpoint_id" required><option value="">Chọn API lấy token</option><template x-for="t in tokens" :key="t.id"><option :value="t.id" :selected="t.id == form.token_endpoint_id" x-text="t.name"></option></template></select></label></template>
        <template x-if="form.type === 'data'"><label>Dữ liệu nhận về<select x-model="form.provides" required><option value="">Chọn dữ liệu</option><template x-for="[key, label] in Object.entries(PROVIDES)" :key="key"><option :value="key" :selected="key === form.provides" x-text="label"></option></template></select></label></template>
        <template x-if="otherServer"><label>Mật khẩu của API lấy token<span class="secret" x-data="{ shown: false }" @submit.window="shown = false"><input type="password" :type="shown ? 'text' : 'password'" x-model="form.password" maxlength="255" autocomplete="off"><button type="button" class="link" @click="shown = !shown" x-text="shown ? 'Ẩn' : 'Xem'" :data-icon="shown ? 'an' : 'xem'" :title="shown ? 'Ẩn mật khẩu' : 'Xem mật khẩu đang gõ'" data-icon="xem">Xem</button></span></label></template>
        <label>Trạng thái<select x-model="form.active"><option value="1">Bật</option><option value="0">Tắt</option></select></label>
      </div>
      <p class="muted" x-show="otherServer">Địa chỉ này nằm ở máy chủ khác với API lấy token. Nhập mật khẩu của API lấy token để cho phép gửi token tới đó.</p>
      <p class="muted" x-show="form.type === 'data' && !tokens.length">Chưa có API lấy token nào. Hãy thêm loại 1 trước.</p>
      <details>
        <summary>Nâng cao</summary>
        <div class="grid">
          <template x-if="form.type === 'token'"><label>Tên trường tài khoản<input x-model="form.username_field" maxlength="50" autocapitalize="none"></label></template>
          <template x-if="form.type === 'token'"><label>Tên trường mật khẩu<input x-model="form.password_field" maxlength="50" autocapitalize="none"></label></template>
          <template x-if="form.type === 'token'"><label>Kiểu gửi<select x-model="form.login_format"><option value="json">JSON</option><option value="form">Form</option></select></label></template>
          <template x-if="form.type === 'token'"><label>Header gửi token<input x-model="form.token_header" maxlength="50"></label></template>
          <template x-if="form.type === 'token'"><label>Chữ đứng trước token<input x-model="form.token_prefix" maxlength="20" placeholder="để trống nếu không có"></label></template>
          <template x-if="form.type === 'data'"><label>Cách gọi<select x-model="form.method"><option>GET</option><option>POST</option></select></label></template>
          <template x-if="form.type === 'data'"><label>Vị trí danh sách trong kết quả<input x-model="form.list_path" maxlength="100" placeholder="để trống thì tự tìm" autocapitalize="none"></label></template>
          <label>Chờ tối đa (giây)<input type="number" x-model="form.timeout"></label>
        </div>
      </details>
      <p>
        <button :disabled="busy" data-icon="luu">Lưu</button>
        <button type="button" class="alt" x-show="form.id" @click="edit(null)" data-icon="dong" title="Không sửa nữa">Hủy</button>
      </p>
    </form>
  </div>
</template>
