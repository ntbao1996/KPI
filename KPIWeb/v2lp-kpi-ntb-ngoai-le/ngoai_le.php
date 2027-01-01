<p class="muted">Miễn tính đi trễ lâu dài theo người. Bảng công vẫn hiện số phút trễ nhưng không đếm lỗi. Về sớm vẫn tính bình thường.</p>
<template x-if="data">
  <div>
    <div class="table"><table>
      <thead><tr><th>Nhân viên</th><th>Buổi</th><th>Từ ngày</th><th>Đến ngày</th><th>Lý do</th><th></th></tr></thead>
      <tbody>
        <template x-for="x in cut(data.exemptions, 'list')" :key="x.id">
          <tr>
            <td x-text="x.name"></td><td x-text="data.sessions[x.session]"></td><td x-text="dmy(x.starts_on)"></td><td x-text="x.ends_on ? dmy(x.ends_on) : 'chưa có hạn'"></td><td x-text="x.reason"></td>
            <td><button class="alt" x-show="can('exemptions.edit')" :disabled="busy" @click="edit(x)" data-icon="sua">Sửa</button> <button class="alt" x-show="can('exemptions.delete')" :disabled="busy" @click="remove(x)" data-icon="xoa">Xóa</button></td>
          </tr>
        </template>
        <tr x-show="!data.exemptions.length"><td colspan="6">Chưa có ngoại lệ nào.</td></tr>
      </tbody>
    </table></div>
<?php phan_trang('data.exemptions', 'list') ?>
    <h2 x-show="can('exemptions.edit')" x-text="form.id ? 'Sửa ngoại lệ' : 'Thêm ngoại lệ'"></h2>
    <form class="row" x-show="can('exemptions.edit')" @submit.prevent="save()">
      <label>Nhân viên<select x-model="form.employee_id" required><option value=""></option><template x-for="p in data.people" :key="p.id"><option :value="p.id" :selected="p.id == form.employee_id" x-text="p.name"></option></template></select></label>
      <label>Buổi<select x-model="form.session"><template x-for="[key, label] in Object.entries(data.sessions)" :key="key"><option :value="key" :selected="key === form.session" x-text="label"></option></template></select></label>
      <label>Từ ngày<input type="date" x-model="form.starts_on" required></label>
      <label>Đến ngày<input type="date" x-model="form.ends_on"></label>
      <label>Lý do<input x-model="form.reason" required maxlength="255"></label>
      <button :disabled="busy" data-icon="luu">Lưu</button>
      <button type="button" class="alt" x-show="form.id" @click="edit(null)" data-icon="dong" title="Không sửa nữa">Hủy</button>
    </form>
  </div>
</template>
