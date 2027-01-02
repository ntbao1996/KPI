<?php
// Dùng chung cho trang Khoa phòng và trang Chức danh.
$one = $page === 'khoa_phong' ? 'khoa phòng' : 'chức danh';
$need = $page === 'khoa_phong' ? 'departments' : 'units';
?>
<?php if ($page === 'khoa_phong') { ?>
<p role="group" aria-label="Cách xem" x-show="can('departments.link')">
  <button type="button" :class="{ alt: tab !== 'list' }" :aria-pressed="tab === 'list'" @click="show('list')" data-icon="ds">Danh sách</button>
  <button type="button" :class="{ alt: tab !== 'external' }" :aria-pressed="tab === 'external'" @click="show('external')" x-text="external?.departments.length && addable.length ? `Nạp dữ liệu (${addable.length} chưa ghép)` : 'Nạp dữ liệu'" data-icon="nap" title="Nạp khoa phòng từ API hoặc file">Nạp từ API, file</button>
</p>
<?php } ?>
<div x-show="tab === 'list'">
<p class="muted"><?= $page === 'khoa_phong' ? 'Khoa phòng ghi trong thông tin nhân viên.' : 'Chức danh là cách chia trong bảng giờ làm việc, khác với khoa phòng.' ?> Số lượt chấm mỗi ngày lấy theo nhân viên trước, rồi chức danh, rồi khoa phòng; không đặt ở đâu thì là 4 lượt.</p>
<template x-if="data">
  <div class="panel">
    <div class="bar">
      <input type="search" x-model="q" placeholder="Tìm tên <?= $one ?>" aria-label="Tìm <?= $one ?>">
      <span class="muted" x-text="rows.length === data.rows.length ? `${rows.length} <?= $one ?>` : `${rows.length}/${data.rows.length} <?= $one ?>`"></span>
      <span class="end"><button type="button" x-show="can('<?= $need ?>.edit')" :disabled="busy" @click="edit(null)" data-icon="them" title="Thêm <?= $one ?>">Thêm</button>
      <button type="button" class="alt" x-show="can('<?= $need ?>.edit')" :disabled="busy || chosen.length !== 1" @click="edit(data.rows.find((r) => r.id === chosen[0]))" data-icon="sua" title="Sửa dòng đang chọn">Sửa</button>
      <button type="button" class="alt" x-show="can('<?= $need ?>.delete')" :disabled="busy || !chosen.length" @click="remove()" x-text="chosen.length ? `Xóa (${chosen.length})` : 'Xóa'" data-icon="xoa" title="Xóa các dòng đang chọn"></button></span>
    </div>
    <template x-if="form"><form class="row" @submit.prevent="save()">
      <label>Tên <?= $one ?><input x-ref="name" x-model="form.name" required maxlength="120" size="40"></label>
      <label>Số lượt chấm mỗi ngày<select x-model="form.punches_per_day"><option value="">Không đặt</option><option value="2">2 lượt</option><option value="4">4 lượt</option></select></label>
<?php if ($page === 'khoa_phong') { ?>
      <label>Trưởng khoa phòng<select x-model="form.head_id"><option value="">Chưa chọn</option>
        <template x-for="[label, people] in heads" :key="label"><optgroup :label="label"><template x-for="p in people" :key="p.id"><option :value="p.id" :selected="p.id == form.head_id" x-text="p.name"></option></template></optgroup></template>
      </select></label>
<?php } ?>
      <button :disabled="busy" x-text="form?.id ? 'Lưu' : 'Thêm'" :data-icon="form?.id ? 'luu' : 'them'"></button>
      <button type="button" class="alt" @click="form = null" data-icon="dong">Hủy</button>
    </form></template>
    <div class="table"><table>
      <thead><tr><th><input type="checkbox" aria-label="Chọn cả trang này" title="Chọn cả trang này" x-effect="$el.checked = allChosen(cut(rows, 'list').map((r) => r.id), chosen)" @change="chosen = choosePage(cut(rows, 'list').map((r) => r.id), chosen, $el.checked)"></th><th>Tên</th><th>Lượt chấm mỗi ngày</th><th>Số nhân viên</th><?php if ($page === 'khoa_phong') { ?><th>Trưởng khoa phòng</th><?php } ?><th></th></tr></thead>
      <tbody>
        <template x-for="r in cut(rows, 'list')" :key="r.id">
          <tr>
            <td><input type="checkbox" :value="r.id" x-model.number="chosen" :aria-label="`Chọn ${r.name}`"></td>
            <td><strong x-text="r.name"></strong></td>
            <td><span :class="{ muted: !r.punches_per_day }" x-text="r.punches_per_day ? `${r.punches_per_day} lượt` : 'không đặt'"></span></td>
            <td><?php if ($page === 'khoa_phong') { ?><a x-show="r.employees_count" :href="can('employees.view') && `?page=nhan_vien&dept=${encodeURIComponent(r.name)}`" x-text="`${r.employees_count} người`"></a><span class="muted" x-show="!r.employees_count">0</span><?php } else { ?><span :class="{ muted: !r.employees_count }" x-text="r.employees_count"></span><?php } ?></td>
            <?php if ($page === 'khoa_phong') { ?><td><span :class="{ muted: !r.head_name }" x-text="r.head_name ?? 'chưa chọn'"></span></td><?php } ?>

            <td><button type="button" class="link" x-show="can('<?= $need ?>.edit')" :disabled="busy" @click="edit(r)" data-icon="sua">Sửa</button></td>
          </tr>
        </template>
        <tr x-show="!rows.length"><td></td><td colspan="5" x-text="data.rows.length ? 'Không có <?= $one ?> phù hợp.' : 'Chưa có <?= $one ?> nào.'"></td></tr>
      </tbody>
    </table></div>
<?php phan_trang('rows', 'list') ?>
  </div>
</template>
</div>
<?php if ($page === 'khoa_phong') {
    require __DIR__.'/khoa_phong_ngoai.php';
} ?>
