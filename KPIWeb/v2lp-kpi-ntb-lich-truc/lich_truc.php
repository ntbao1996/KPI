<form class="row" @submit.prevent="run(() => load())">
  <label>Tháng<input type="month" x-model="month" required></label>
  <button :disabled="busy" data-icon="tim">Xem</button>
  <button type="button" x-show="data && can('calendar.edit')" :disabled="busy" @click="createAuto()" data-icon="lich" title="Xếp cả tháng, mỗi loại trực nối tiếp vòng của nhóm mình">Tạo tự động</button>
  <button type="button" class="alt" x-show="data && can('calendar.edit')" :disabled="busy" @click="openPlan()" data-icon="sua" title="Tự chọn nhóm trực ngày 1 rồi tạo lịch cả tháng">Tạo lịch tháng</button>
  <button type="button" class="alt" x-show="data && can('calendar.edit')" :disabled="busy" @click="openGroups()" data-icon="nguoi" title="Các nhóm trực xoay vòng của từng loại">Nhóm trực</button>
  <button type="button" class="alt" x-show="data && can('calendar.edit')" :disabled="busy" @click="openSurgery()" data-icon="chon" title="Các thứ có mổ trong tuần, tự ghi Có mổ hoặc Không mổ khi tạo lịch">Lịch mổ</button>
</form>
<template x-if="data">
  <div>
    <p class="muted">Ca trực từ 17:00 đến 07:00 hôm sau, ghi vào ngày vào trực. Bác sĩ lãnh đạo trực từ xa nên không chấm công, chỉ đếm số ca. Ngày lễ, ngày mổ và ghi chú được lưu ngay khi sửa.</p>
    <div class="table"><table>
      <thead><tr><th>Ngày</th><th>Ngày lễ</th><th>Mổ</th><th>Ghi chú</th><th>Loại trực</th><th>Người trực</th></tr></thead>
      <tbody>
        <template x-for="d in data.days" :key="d.date">
          <tr>
            <td x-text="`${WEEKDAYS[d.weekday]} ${dmy(d.date)}`"></td>
            <td><input type="checkbox" x-model="d.is_holiday" :disabled="busy || !can('calendar.edit')" @change="saveDay(d)" :aria-label="`${dmy(d.date)} là ngày lễ`"></td>
            <td><select x-model="d.surgery" :disabled="busy || !can('calendar.edit')" @change="saveDay(d)" :class="{ warn: d.weekday === 5 && d.surgery === '' }" :aria-label="`Mổ ngày ${dmy(d.date)}`"><option value="">Chưa đánh dấu</option><option value="1">Có mổ</option><option value="0">Không mổ</option></select></td>
            <td><input x-model="d.note" maxlength="255" :disabled="busy || !can('calendar.edit')" @change="saveDay(d)" :aria-label="`Ghi chú ngày ${dmy(d.date)}`"></td>
            <td x-text="DUTY[d.duty_type]"></td>
            <td>
              <template x-for="p in d.duties" :key="p.id"><div><span x-text="p.name"></span> <span class="duty-role" x-text="data.roles[p.role]"></span> <button type="button" class="alt" x-show="can('calendar.delete')" :disabled="busy" @click="removeDuty(p.id)" :aria-label="`Xóa ca trực của ${p.name} ngày ${dmy(d.date)}`" data-icon="xoa">Xóa</button></div></template>
              <form class="inline" x-show="can('calendar.edit')" @submit.prevent="addDuty(d)">
                <select x-model="d.add" required :aria-label="`Thêm người trực ngày ${dmy(d.date)}`"><option value="">Thêm người…</option><template x-for="p in data.people" :key="p.id"><option :value="p.id" x-text="p.name"></option></template></select>
                <select x-model="d.role" x-show="d.add" :aria-label="`Loại trực ngày ${dmy(d.date)}`"><template x-for="[key, label] in Object.entries(data.roles)" :key="key"><option :value="key" :selected="key === d.role" x-text="label"></option></template></select>
                <button :disabled="busy" x-show="d.add" data-icon="them">Thêm</button>
              </form>
            </td>
          </tr>
        </template>
      </tbody>
    </table></div>
    <template x-if="data.totals.length">
      <div>
        <h2>Số ca trực trong tháng</h2>
        <div class="table"><table>
          <thead><tr><th>Tên</th><template x-for="[key, label] in Object.entries(data.roles)" :key="key"><th class="num" x-text="label"></th></template></tr></thead>
          <tbody><template x-for="(t, i) in cut(data.totals, 'totals')" :key="i"><tr><td x-text="t.name"></td><template x-for="key in Object.keys(data.roles)" :key="key"><td class="num" x-text="t[key] || '-'"></td></template></tr></template></tbody>
        </table></div>
<?php phan_trang('data.totals', 'totals') ?>
      </div>
    </template>
  </div>
</template>
<dialog class="modal small" x-ref="surgery" aria-labelledby="surgery-title">
  <template x-if="surgery">
  <form @submit.prevent="saveSurgery()">
    <header><h2 id="surgery-title">Lịch mổ trong tuần</h2><span class="muted">Tạo lịch tháng thì ngày được tick tự ghi Có mổ, ngày khác ghi Không mổ</span></header>
    <div class="body">
      <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
      <div class="weekdays"><template x-for="n in [1, 2, 3, 4, 5, 6, 7]" :key="n"><label class="check"><input type="checkbox" :value="n" x-model.number="surgery"> <span x-text="n === 7 ? 'Chủ nhật' : `Thứ ${['Hai', 'Ba', 'Tư', 'Năm', 'Sáu', 'Bảy'][n - 1]}`"></span></label></template></div>
      <p class="muted">Chỉ ghi vào ngày chưa đánh dấu. Sửa lịch này không làm đổi những ngày đã ghi.</p>
    </div>
    <footer><button type="button" class="alt" @click="$refs.surgery.close()" data-icon="dong">Hủy</button><button :disabled="busy" data-icon="luu">Lưu</button></footer>
  </form>
  </template>
</dialog>
<dialog class="modal small" x-ref="plan" aria-labelledby="plan-title">
  <template x-if="plan">
  <form @submit.prevent="createMonth('manual')">
    <header><h2 id="plan-title" x-text="`Tạo lịch trực tháng ${plan.month.split('-').reverse().join('/')}`"></h2><span class="muted">Đã chọn sẵn nhóm nối tiếp theo vòng</span></header>
    <div class="body">
      <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
      <h3>Nhóm trực ngày 1</h3>
      <template x-for="[role, r] in Object.entries(plan.roles)" :key="role"><div class="start">
        <b x-text="data.roles[role]"></b>
        <select x-show="r.groups.length" x-model="plan.starts[role]" :aria-label="`${data.roles[role]}: nhóm trực ngày 1`"><option value="">Không xếp loại này</option><template x-for="(g, i) in r.groups" :key="i"><option :value="String(i)" :selected="String(i) === plan.starts[role]" x-text="`Nhóm ${i + 1}: ${names(g)}`"></option></template></select>
        <span x-show="!r.groups.length" class="muted">Chưa có nhóm. <button type="button" class="link" :disabled="busy" @click="$refs.plan.close(); openGroups(role)" data-icon="nguoi">Tạo nhóm</button></span>
      </div></template>
      <label class="check" x-show="can('calendar.delete')"><input type="checkbox" x-model="plan.replace"> Xếp lại từ đầu: xóa các ca đã có từ hôm nay đến cuối tháng của những loại được xếp</label>
      <p class="muted" x-show="!plan.replace">Ngày đã có người trực thì giữ nguyên, chỉ điền chỗ còn trống.</p>
    </div>
    <footer><button type="button" class="alt" @click="$refs.plan.close()" data-icon="dong">Hủy</button><button type="button" class="alt" :disabled="busy || !plan.previous" @click="createMonth('continue')" data-icon="sau" :title="plan.previous ? 'Mỗi loại nối tiếp vòng của tháng trước, không dùng phần đang chọn ở trên' : 'Tháng trước chưa có lịch trực'">Nối tiếp tháng trước</button><button :disabled="busy" data-icon="luu">Tạo lịch</button></footer>
  </form>
  </template>
</dialog>
<dialog class="modal" x-ref="groups" aria-labelledby="groups-title">
  <template x-if="groups">
  <form @submit.prevent="saveGroups()">
    <header><h2 id="groups-title">Nhóm trực</h2><span class="muted">Mỗi đêm một nhóm, lần lượt theo thứ tự, hết thì quay lại nhóm 1</span></header>
    <div class="body">
      <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
      <p role="group" aria-label="Loại trực"><template x-for="[key, label] in Object.entries(data.roles)" :key="key"><button type="button" :class="{ alt: groups.role !== key }" :aria-pressed="groups.role === key" :disabled="busy" @click="pickRole(key)" x-text="`${label} (${groups.all[key].groups.length})`"></button></template></p>
      <p class="muted" x-show="groups.role !== 'nurse'">Trực theo thứ thì xếp đủ 7 nhóm: nhóm 1 là thứ Hai, nhóm 7 là Chủ nhật. Một người được ở nhiều nhóm.</p>
      <div class="table"><table class="plan">
        <thead><tr><th>Nhóm</th><th>Người 1</th><th>Người 2, nếu có</th><th>Người 3, nếu có</th><th></th></tr></thead>
        <tbody><template x-for="(g, i) in groups.list" :key="g.key"><tr><td x-text="`Nhóm ${i + 1}`"></td>
          <template x-for="k in [0, 1, 2]" :key="k"><td><select x-model="g.ids[k]" :aria-label="`Nhóm ${i + 1}, người ${k + 1}`"><option value="">-</option><template x-for="p in data.people" :key="p.id"><option :value="p.id" :selected="p.id == g.ids[k]" x-text="p.name"></option></template></select></td></template>
          <td><button type="button" class="alt" x-show="groups.list.length > 1" @click="groups.list.splice(i, 1)" data-icon="xoa" :title="`Bỏ nhóm ${i + 1}`">Bỏ</button></td>
        </tr></template></tbody>
      </table></div>
      <p><button type="button" class="alt" x-show="groups.list.length < 31" @click="addGroup()" data-icon="them">Thêm nhóm</button></p>
      <p class="muted">Lưu từng loại một. Sửa nhóm không làm đổi ca trực đã tạo.</p>
      <p class="msg ok" x-show="groups.saved" x-text="groups.saved" role="status"></p>
    </div>
    <footer><button type="button" class="alt" @click="$refs.groups.close()" data-icon="dong">Đóng</button><button :disabled="busy" data-icon="luu" x-text="`Lưu ${data.roles[groups.role]}`"></button></footer>
  </form>
  </template>
</dialog>
