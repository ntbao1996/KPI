<p role="group" aria-label="Loại lịch">
  <button type="button" :class="{ alt: tab !== 'actual' }" :aria-pressed="tab === 'actual'" :disabled="busy" @click="show('actual')" data-icon="lich" title="Lịch từng tuần, dùng để tính công">Thực tế</button>
  <button type="button" :class="{ alt: tab !== 'fixed' }" :aria-pressed="tab === 'fixed'" :disabled="busy" @click="show('fixed')" data-icon="nguoi" title="Lịch tuần lặp lại của từng người">Cố định</button>
</p>
<template x-if="tab === 'actual' && week">
  <div>
    <div class="panel nopick">
      <div class="bar">
        <button type="button" class="alt" :disabled="busy" @click="openWeek(week.previous)" data-icon="truoc" title="Tuần trước">Trước</button>
        <input type="date" :value="week.week" :disabled="busy" @change="$el.value && openWeek($el.value)" aria-label="Xem tuần có ngày">
        <button type="button" class="alt" :disabled="busy" @click="openWeek(week.next)" data-icon="sau" title="Tuần sau">Sau</button>
        <b x-text="`${dmy(week.week)} – ${dmy(week.days[6].date)}`"></b>
        <span class="end"><input type="search" x-model="q" maxlength="150" placeholder="Tìm tên, chức danh" aria-label="Tìm tên, chức danh"><label><input type="checkbox" x-model="onlyChanged"> Chỉ người có sửa</label></span>
      </div>
      <div class="table wide"><table class="week">
        <thead><tr><th>Tên</th><template x-for="d in week.days" :key="d.date"><th><span x-text="`${WEEKDAYS[d.weekday]} ${dmy(d.date).slice(0, 5)}`"></span><small x-text="d.is_holiday ? 'Ngày lễ' : d.weekday !== 5 ? '' : d.has_surgery === null ? 'Chưa đánh dấu mổ' : d.has_surgery ? 'Có mổ' : 'Không mổ'"></small></th></template><th>Giờ</th></tr></thead>
        <tbody>
          <template x-for="e in cut(shown, 'week')" :key="e.id">
            <tr>
              <td><b x-text="e.name"></b><small x-text="e.group"></small></td>
              <template x-for="c in e.cells" :key="c.date"><td><button type="button" class="slot" :class="{ changed: c.changed }" :disabled="!c.working || !can('schedules.edit')" @click="edit(e, c)" :title="c.title"><span x-text="c.am"></span><span x-text="c.pm"></span></button></td></template>
              <td class="num" x-text="e.hours"></td>
            </tr>
          </template>
          <tr x-show="!shown.length"><td colspan="9">Không có nhân viên nào.</td></tr>
        </tbody>
      </table></div>
    </div>
<?php phan_trang('shown', 'week') ?>
    <p class="muted"><span class="slot changed key">Đã sửa</span> là ngày khác lịch cố định. Bảng công tính theo lịch này. Nghỉ phép, nghỉ bù thì làm đơn, không xóa buổi ở đây.</p>
    <dialog class="modal small" x-ref="day" aria-labelledby="day-title">
      <form @submit.prevent="saveDay()">
        <header><h2 id="day-title" x-text="form2.name"></h2><span class="muted" x-text="form2.label"></span></header>
        <div class="body">
          <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
<?php foreach (['am' => 'Sáng', 'pm' => 'Chiều'] as $session => $label) { ?>
          <p class="tools"><b class="session"><?= $label ?></b><input type="time" x-model="form2.s.<?= $session ?>.from" aria-label="<?= $label ?>, từ"> – <input type="time" x-model="form2.s.<?= $session ?>.to" aria-label="<?= $label ?>, đến">
            <button type="button" class="alt" @click="form2.s.<?= $session ?> = { from: '', to: '' }" data-icon="dong" title="Không làm buổi <?= mb_strtolower($label) ?>">Nghỉ</button></p>
<?php } ?>
          <p class="muted">Để trống cả hai ô nếu không làm buổi đó.</p>
        </div>
        <footer>
          <button type="button" class="alt" x-show="form2.changed" :disabled="busy" @click="resetDay()" data-icon="lui" title="Bỏ phần đã sửa, trở về lịch cố định">Về cố định</button>
          <button type="button" class="alt" @click="$refs.day.close()" data-icon="dong">Hủy</button>
          <button :disabled="busy" data-icon="luu">Lưu</button>
        </footer>
      </form>
    </dialog>
  </div>
</template>
<template x-if="tab === 'fixed' && data">
  <div>
    <template x-if="period">
      <div>
        <form class="row" @submit.prevent="run(() => load())">
          <label>Đợt lịch<select x-model="periodId"><template x-for="p in data.periods" :key="p.id"><option :value="p.id" :selected="p.id == periodId" x-text="`${dmy(p.starts_on)}: ${p.name}`"></option></template></select></label>
          <button data-icon="tim">Xem</button>
        </form>
        <p class="muted" x-text="`Lịch gốc của từng người, áp dụng từ ${dmy(period.starts_on)} đến khi có đợt sau. Tổng giờ tuần chưa trừ buổi nghỉ và không gồm thứ Sáu không mổ.`"></p>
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
