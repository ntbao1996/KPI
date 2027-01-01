<template x-if="data">
  <div>
    <div class="table"><table>
      <thead><tr><th>Tên</th><th>Loại</th><th>Địa chỉ</th><th>Serial</th><th>Tải gần nhất</th><th></th></tr></thead>
      <tbody>
        <template x-for="d in cut(data.devices, 'list')" :key="d.id">
          <tr>
            <td><span x-text="d.name"></span> <span class="muted" x-show="!d.enabled">(tắt tự tải)</span></td>
            <td x-text="data.drivers[d.driver] ?? d.driver"></td>
            <td x-text="`${d.host}:${d.port}`"></td>
            <td x-text="d.serial_number"></td>
            <td><span x-text="d.last_sync_at ? `${dmy(d.last_sync_at)} ${hms(d.last_sync_at).slice(0, 5)}` : ''"></span><div class="error" x-show="d.last_error" x-text="d.last_error"></div></td>
            <td>
              <button x-show="can('devices.sync')" :disabled="busy" @click="act(d, 'sync')" data-icon="tai" title="Tải dữ liệu từ máy">Tải</button>
              <button class="alt" x-show="can('devices.sync')" :disabled="busy" @click="act(d, 'test')" data-icon="thu" title="Thử kết nối tới máy">Thử</button>
              <button class="alt" x-show="can('devices.edit')" :disabled="busy" @click="edit(d)" data-icon="sua">Sửa</button>
              <button class="alt" x-show="can('devices.delete')" :disabled="busy" @click="remove(d)" data-icon="xoa">Xóa</button>
            </td>
          </tr>
        </template>
        <tr x-show="!data.devices.length"><td colspan="6">Chưa khai báo máy nào.</td></tr>
      </tbody>
    </table></div>
<?php phan_trang('data.devices', 'list') ?>

    <h2 x-show="can('devices.edit')" x-text="form.id ? 'Sửa máy' : 'Thêm máy'"></h2>
    <form class="row" x-show="can('devices.edit')" @submit.prevent="save()">
      <label>Tên máy<input x-ref="name" x-model="form.name" required maxlength="100"></label>
      <label>Loại máy<select x-model="form.driver"><template x-for="[key, label] in Object.entries(data.drivers)" :key="key"><option :value="key" :selected="key === form.driver" x-text="label"></option></template></select></label>
      <label>IP hoặc tên miền<input x-model="form.host" required maxlength="255"></label>
      <label>Cổng<input type="number" x-model="form.port" required min="1" max="65535"></label>
      <label>Số máy<input type="number" x-model="form.machine_number" required min="1" max="255"></label>
      <label>Mật khẩu kết nối<span class="secret" x-data="{ shown: false }" @submit.window="shown = false"><input type="password" :type="shown ? 'text' : 'password'" x-model="form.comm_password" inputmode="numeric" autocomplete="off" :placeholder="form.id ? 'giữ nguyên' : 'không có'"><button type="button" class="link" @click="shown = !shown" x-text="shown ? 'Ẩn' : 'Xem'" :data-icon="shown ? 'an' : 'xem'" :title="shown ? 'Ẩn mật khẩu' : 'Xem mật khẩu đang gõ'" data-icon="xem">Xem</button></span></label>
      <label>Tự tải định kỳ<input type="checkbox" x-model="form.enabled"></label>
      <button :disabled="busy" data-icon="luu">Lưu</button>
      <button type="button" class="alt" x-show="form.id" @click="edit(null)" data-icon="dong" title="Không sửa nữa">Hủy</button>
    </form>

    <template x-if="data.devices.length && can('devices.sync')">
      <div>
        <h2>Nhập file attlog.dat từ USB</h2>
        <form class="row" @submit.prevent="importFile($el)">
          <label>Dữ liệu của máy<select name="device_id" x-model="importTo"><template x-for="d in data.devices" :key="d.id"><option :value="d.id" :selected="d.id == importTo" x-text="d.name"></option></template></select></label>
          <label>File<input type="file" name="file" accept=".dat,.txt" required></label>
          <button :disabled="busy" data-icon="nap">Nạp file</button>
        </form>
      </div>
    </template>
  </div>
</template>
