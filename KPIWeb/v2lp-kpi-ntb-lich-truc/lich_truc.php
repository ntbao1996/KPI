<form class="row" @submit.prevent="run(() => load())">
  <label>Tháng<input type="month" x-model="month" required></label>
  <button :disabled="busy" data-icon="tim">Xem</button>
  <button type="button" x-show="data && can('calendar.edit')" :disabled="busy" @click="openPlan()" data-icon="lich" title="Tạo lịch trực cả tháng theo mẫu">Tạo lịch tháng</button>
  <button type="button" class="alt" x-show="data && can('calendar.edit')" :disabled="busy" @click="openGroups()" data-icon="nguoi" title="Các nhóm điều dưỡng trực xoay vòng">Nhóm trực</button>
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
<dialog class="modal" x-ref="plan" aria-labelledby="plan-title">
  <template x-if="plan">
  <form @submit.prevent="createMonth()">
    <header><h2 id="plan-title" x-text="`Tạo lịch trực tháng ${plan.month.split('-').reverse().join('/')}`"></h2><span class="muted">Đã điền sẵn theo lịch trước đó nếu có</span></header>
    <div class="body">
      <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
      <h3>Theo thứ trong tuần</h3>
      <div class="table"><table class="plan">
        <thead><tr><th>Thứ</th><template x-for="role in Object.keys(plan.weekly)" :key="role"><th x-text="data.roles[role]"></th></template></tr></thead>
        <tbody><template x-for="n in 7" :key="n"><tr><td x-text="WEEKDAYS[n]"></td>
          <template x-for="role in Object.keys(plan.weekly)" :key="role"><td><select x-model="plan.weekly[role][n]" :aria-label="`${data.roles[role]}, ${WEEKDAYS[n]}`"><option value="">-</option><template x-for="p in data.people" :key="p.id"><option :value="p.id" :selected="p.id == plan.weekly[role][n]" x-text="p.name"></option></template></select></td></template>
        </tr></template></tbody>
      </table></div>
      <h3>Điều dưỡng theo nhóm trực</h3>
      <p x-show="!plan.groups.length">Chưa có nhóm trực. <button type="button" class="link" :disabled="busy" @click="$refs.plan.close(); openGroups()" data-icon="nguoi">Tạo nhóm</button></p>
      <label x-show="plan.groups.length">Nhóm trực ngày 1<select x-model="plan.start"><option value="">Không xếp điều dưỡng</option><template x-for="(g, i) in plan.groups" :key="i"><option :value="String(i)" :selected="String(i) === plan.start" x-text="`Nhóm ${i + 1}: ${names(g)}`"></option></template></select></label>
      <label class="check" x-show="can('calendar.delete')"><input type="checkbox" x-model="plan.replace"> Xếp lại từ đầu: xóa các ca đã có từ hôm nay đến cuối tháng</label>
      <p class="muted" x-show="!plan.replace">Ngày đã có người trực thì giữ nguyên, chỉ điền chỗ còn trống.</p>
    </div>
    <footer><button type="button" class="alt" @click="$refs.plan.close()" data-icon="dong">Hủy</button><button type="button" class="alt" :disabled="busy || !plan.previous || !plan.groups.length" @click="createMonth(true)" data-icon="sau" :title="plan.previous ? 'Lấy bác sĩ, bảo vệ như tháng trước, điều dưỡng tiếp nhóm kế sau; không dùng phần đang chọn ở trên' : 'Tháng trước chưa có lịch trực'">Nối tiếp tháng trước</button><button :disabled="busy" data-icon="luu">Tạo lịch</button></footer>
  </form>
  </template>
</dialog>
<dialog class="modal" x-ref="groups" aria-labelledby="groups-title">
  <template x-if="groups">
  <form @submit.prevent="saveGroups()">
    <header><h2 id="groups-title">Nhóm trực điều dưỡng</h2><span class="muted">Các nhóm trực lần lượt theo thứ tự này, hết thì quay lại nhóm 1</span></header>
    <div class="body">
      <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
      <div class="table"><table class="plan">
        <thead><tr><th>Nhóm</th><th>Người 1</th><th>Người 2</th><th>Người 3, nếu có</th><th></th></tr></thead>
        <tbody><template x-for="(g, i) in groups" :key="g.key"><tr><td x-text="`Nhóm ${i + 1}`"></td>
          <template x-for="k in [0, 1, 2]" :key="k"><td><select x-model="g.ids[k]" :aria-label="`Nhóm ${i + 1}, người ${k + 1}`"><option value="">-</option><template x-for="p in data.people" :key="p.id"><option :value="p.id" :selected="p.id == g.ids[k]" x-text="p.name"></option></template></select></td></template>
          <td><button type="button" class="alt" x-show="groups.length > 1" @click="groups.splice(i, 1)" data-icon="xoa" :title="`Bỏ nhóm ${i + 1}`">Bỏ</button></td>
        </tr></template></tbody>
      </table></div>
      <p><button type="button" class="alt" x-show="groups.length < 31" @click="addGroup()" data-icon="them">Thêm nhóm</button></p>
      <p class="muted">Sửa nhóm không làm đổi ca trực đã tạo.</p>
    </div>
    <footer><button type="button" class="alt" @click="$refs.groups.close()" data-icon="dong">Hủy</button><button :disabled="busy" data-icon="luu">Lưu nhóm</button></footer>
  </form>
  </template>
</dialog>
