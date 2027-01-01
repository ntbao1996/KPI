<template x-if="data">
  <div>
    <template x-if="period">
      <div>
        <form class="row" @submit.prevent="run(() => load())">
          <label>Đợt lịch<select x-model="periodId"><template x-for="p in data.periods" :key="p.id"><option :value="p.id" :selected="p.id == periodId" x-text="`${dmy(p.starts_on)}: ${p.name}`"></option></template></select></label>
          <button data-icon="tim">Xem</button>
        </form>
        <p class="muted" x-text="`Áp dụng từ ${dmy(period.starts_on)} đến khi có đợt sau. Tổng giờ tuần chưa trừ buổi nghỉ và không gồm thứ Sáu không mổ.`"></p>
        <div class="table wide"><table>
          <thead><tr><th>Tên</th><th>Chức danh</th><template x-for="r in data.rows" :key="r.key"><th x-text="r.label"></th></template><th>Giờ/tuần</th></tr></thead>
          <tbody>
            <template x-for="e in cut(data.employees, 'list')" :key="e.id">
              <tr>
                <td><a :href="`?page=lich_nhan_vien&period=${data.period_id}&id=${e.id}`" x-text="e.name"></a></td><td x-text="e.group"></td>
                <template x-for="r in data.rows" :key="r.key"><td><div x-text="e.slots[r.key + '-am'] ?? '-'"></div><div x-text="e.slots[r.key + '-pm'] ?? '-'"></div></td></template>
                <td x-text="e.hours"></td>
              </tr>
            </template>
          </tbody>
        </table></div>
<?php phan_trang('data.employees', 'list') ?>
      </div>
    </template>
    <p x-show="!period">Chưa có đợt lịch nào.</p>
    <h2 x-show="can('schedules.edit')">Thêm đợt lịch</h2>
    <form class="row" x-show="can('schedules.edit')" @submit.prevent="add()">
      <label>Tên đợt<input x-model="form.name" required maxlength="150"></label>
      <label>Áp dụng từ<input type="date" x-model="form.starts_on" required></label>
      <label>Chép lịch từ<select x-model="form.copy_from"><option value="">Để trống</option><template x-for="p in data.periods" :key="p.id"><option :value="p.id" :selected="p.id == form.copy_from" x-text="p.name"></option></template></select></label>
      <button :disabled="busy" data-icon="them">Thêm</button>
    </form>
  </div>
</template>
