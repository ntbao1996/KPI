<div class="duty-bar">
  <div class="month" role="search" aria-label="Chọn tháng">
    <button type="button" class="alt" :disabled="busy" @click="move(-1)" data-icon="truoc" title="Tháng trước">Trước</button>
    <input type="month" x-model="month" required :disabled="busy" @change="month && run(() => load())" aria-label="Tháng">
    <button type="button" class="alt" :disabled="busy" @click="move(1)" data-icon="sau" title="Tháng sau">Sau</button>
  </div>
  <p role="group" aria-label="Cách xem"><button type="button" :class="{ alt: show !== 'bang' }" :aria-pressed="show === 'bang'" @click="setShow('bang')">Bảng tháng</button><button type="button" :class="{ alt: show !== 'ngay' }" :aria-pressed="show === 'ngay'" @click="setShow('ngay')">Từng ngày</button></p>
  <div class="files" x-show="data" x-cloak>
    <button type="button" class="alt" x-show="show === 'bang'" @click="print()" data-icon="in" title="In bảng lịch trực, khổ A4 ngang">In</button>
    <button type="button" class="alt" @click="download(false)" data-icon="xuat" title="Tải lịch trực tháng này ra Excel">Xuất Excel</button>
  </div>
  <div class="make" x-show="data && can('calendar.edit')" x-cloak>
    <div><button type="button" :disabled="busy" @click="createAuto()" data-icon="lich" title="Xếp cả tháng, mỗi loại trực nối tiếp vòng của nhóm mình">Tạo tự động</button>
    <button type="button" class="alt" :disabled="busy" @click="openPlan()" data-icon="sua" title="Tự chọn nhóm trực ngày 1 rồi tạo lịch cả tháng">Chọn nhóm</button>
    <button type="button" class="alt" :disabled="busy" @click="openImport()" data-icon="nap" title="Nạp lịch trực tháng từ file Excel hoặc ảnh">Nạp lịch</button></div>
    <div><span class="muted">Thiết lập</span>
    <button type="button" class="alt" :disabled="busy" @click="openGroups()" data-icon="nguoi" title="Các nhóm trực xoay vòng của từng loại">Nhóm trực</button>
    <button type="button" class="alt" :disabled="busy" @click="openSurgery()" data-icon="chon" title="Các thứ có mổ trong tuần, tự ghi Có mổ hoặc Không mổ khi tạo lịch">Lịch mổ</button></div>
  </div>
</div>
<template x-if="data">
  <div>
    <p class="msg warn" x-show="missing().length" x-text="missing().join(' ')"></p>
    <template x-if="show === 'bang'">
      <section class="sheet" :class="{ editable: can('calendar.edit') }">
        <h2 x-text="sheetTitle()"></h2>
        <template x-for="(block, b) in [data.days.slice(0, 15), data.days.slice(15)]" :key="b"><div class="table"><table>
          <thead>
            <tr><th>Ngày</th><template x-for="d in block" :key="d.date"><th :class="{ today: d.date === data.today }"><button type="button" :disabled="!can('calendar.edit')" @click="openDay(d.date)" x-text="dmy(d.date).slice(0, 5)" :title="`Sửa ngày ${dmy(d.date)}`"></button></th></template></tr>
            <tr><th>Thứ</th><template x-for="d in block" :key="d.date"><td :class="{ holiday: d.is_holiday, surgery: !d.is_holiday && d.has_surgery }" x-text="WEEKDAYS[d.weekday]" :title="d.note"></td></template></tr>
          </thead>
          <tbody><template x-for="[role, label] in Object.entries(data.roles)" :key="role"><tr><th x-text="label"></th><template x-for="d in block" :key="d.date"><td @click="can('calendar.edit') && openDay(d.date)" :class="{ empty: started(role) && !of(d, role).length }"><template x-for="p in of(d, role)" :key="p.id"><div x-text="p.short" :title="p.name"></div></template></td></template></tr></template></tbody>
        </table></div></template>
        <p class="muted legend"><span class="surgery">Nền vàng</span> ngày có mổ <span class="holiday">Chữ đỏ</span> ngày lễ <span class="screen"><span class="empty">Nền đỏ nhạt</span> chưa có người trực<span x-show="can('calendar.edit')">. Bấm vào một ngày để sửa.</span></span></p>
      </section>
    </template>
    <template x-if="show === 'ngay'">
      <div class="table"><table class="days">
        <thead><tr><th>Ngày</th><th>Lễ</th><th>Mổ</th><th>Ghi chú</th><template x-for="[key, label] in Object.entries(data.roles)" :key="key"><th x-text="label"></th></template><th x-show="can('calendar.edit')"></th></tr></thead>
        <tbody><template x-for="d in data.days" :key="d.date"><tr :class="{ today: d.date === data.today }">
          <td><b x-text="`${WEEKDAYS[d.weekday]} ${dmy(d.date).slice(0, 5)}`" :class="{ holiday: d.is_holiday }"></b><div class="muted" x-show="d.duty_type !== 'normal'" x-text="DUTY[d.duty_type]"></div></td>
          <td><input type="checkbox" x-model="d.is_holiday" :disabled="busy || !can('calendar.edit')" @change="saveDay(d)" :aria-label="`${dmy(d.date)} là ngày lễ`"></td>
          <td><select x-model="d.surgery" :disabled="busy || !can('calendar.edit')" @change="saveDay(d)" :class="{ warn: d.weekday === 5 && d.surgery === '' }" :aria-label="`Mổ ngày ${dmy(d.date)}`"><option value="">Chưa ghi</option><option value="1">Có mổ</option><option value="0">Không mổ</option></select></td>
          <td><input x-model="d.note" maxlength="255" :disabled="busy || !can('calendar.edit')" @change="saveDay(d)" :aria-label="`Ghi chú ngày ${dmy(d.date)}`"></td>
          <template x-for="role in Object.keys(data.roles)" :key="role"><td :class="{ empty: started(role) && !of(d, role).length }"><template x-for="p in of(d, role)" :key="p.id"><div x-text="p.name"></div></template></td></template>
          <td x-show="can('calendar.edit')"><button type="button" class="alt" :disabled="busy" @click="openDay(d.date)" data-icon="sua" :title="`Sửa người trực ngày ${dmy(d.date)}`">Sửa</button></td>
        </tr></template></tbody>
      </table></div>
    </template>
    <template x-if="data.totals.length">
      <div class="totals">
        <h2>Số ca trực trong tháng</h2>
        <div class="table"><table>
          <thead><tr><th>Tên</th><template x-for="[key, label] in Object.entries(data.roles)" :key="key"><th class="num" x-text="label"></th></template><th class="num">Tổng</th></tr></thead>
          <tbody><template x-for="(t, i) in cut(data.totals, 'totals')" :key="i"><tr><td x-text="t.name"></td><template x-for="key in Object.keys(data.roles)" :key="key"><td class="num" x-text="t[key] || '-'"></td></template><td class="num"><b x-text="Object.keys(data.roles).reduce((sum, key) => sum + t[key], 0)"></b></td></tr></template></tbody>
        </table></div>
<?php phan_trang('data.totals', 'totals') ?>
        <p class="muted">Ca trực từ 17:00 đến 07:00 hôm sau, ghi vào ngày vào trực. Bác sĩ lãnh đạo trực từ xa nên không chấm công, chỉ đếm số ca.</p>
      </div>
    </template>
  </div>
</template>
<dialog class="modal small" x-ref="day" aria-labelledby="day-title" @close="day = ''">
  <template x-for="d in (data?.days ?? []).filter((d) => d.date === day)" :key="d.date">
  <form @submit.prevent="addDuty(d)">
    <header><h2 id="day-title" x-text="`${WEEKDAYS[d.weekday]} ${dmy(d.date)}`"></h2><span class="muted" x-text="d.duty_type === 'normal' ? 'Mỗi thay đổi được lưu ngay' : `${DUTY[d.duty_type]}. Mỗi thay đổi được lưu ngay`"></span></header>
    <div class="body">
      <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
      <div class="marks">
        <label class="check"><input type="checkbox" x-model="d.is_holiday" :disabled="busy" @change="saveDay(d)"> Ngày lễ</label>
        <label>Mổ<select x-model="d.surgery" :disabled="busy" @change="saveDay(d)"><option value="">Chưa ghi</option><option value="1">Có mổ</option><option value="0">Không mổ</option></select></label>
        <label>Ghi chú<input x-model="d.note" maxlength="255" :disabled="busy" @change="saveDay(d)"></label>
      </div>
      <h3>Người trực</h3>
      <dl class="duty-list"><template x-for="[role, label] in Object.entries(data.roles)" :key="role"><div>
        <dt x-text="label"></dt>
        <dd><template x-for="p in of(d, role)" :key="p.id"><div><span x-text="p.name"></span><button type="button" class="alt" x-show="can('calendar.delete')" :disabled="busy" @click="removeDuty(p.id)" :aria-label="`Xóa ca trực của ${p.name}`" data-icon="xoa">Xóa</button></div></template><span class="muted" x-show="!of(d, role).length">Chưa có</span></dd>
      </div></template></dl>
      <div class="add">
        <label>Loại trực<select x-model="d.role"><template x-for="[key, label] in Object.entries(data.roles)" :key="key"><option :value="key" :selected="key === d.role" x-text="label"></option></template></select></label>
        <label>Thêm người<select x-model="d.add" required><option value="">Chọn người…</option><template x-for="p in able(d.date)" :key="p.id"><option :value="p.id" x-text="p.name"></option></template></select></label>
        <button :disabled="busy || !d.add" data-icon="them">Thêm</button>
      </div>
    </div>
    <footer><button type="button" class="alt" :disabled="busy || d.date === data.days[0].date" @click="moveDay(-1)" data-icon="truoc">Hôm trước</button><button type="button" class="alt" :disabled="busy || d.date === data.days.at(-1).date" @click="moveDay(1)" data-icon="sau">Hôm sau</button><button type="button" @click="$refs.day.close()" data-icon="dong">Đóng</button></footer>
  </form>
  </template>
</dialog>
<dialog class="modal" x-ref="import" aria-labelledby="import-title">
  <template x-if="file">
  <form @submit.prevent="saveImport()">
    <header><h2 id="import-title" x-text="`Nạp lịch trực tháng ${file.month.split('-').reverse().join('/')}`"></h2><span class="muted">Web đọc file cho bạn xem lại, bấm Nạp mới lưu</span></header>
    <div class="body">
      <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
      <div class="pick"><label>File Excel .xlsx hoặc ảnh PNG, JPG<input type="file" accept=".xlsx,image/png,image/jpeg" :disabled="busy" @change="readFile($event.target)"></label>
      <button type="button" class="alt" @click="download(true)" data-icon="mau" title="Tải file Excel mẫu của tháng này, kèm danh sách tên nhân viên">File mẫu</button></div>
      <p class="muted" x-show="!file.days && !busy">Ảnh phải thẳng, rõ đường kẻ, chụp cả hàng ngày và cột loại trực. Ảnh được đọc ngay trên máy chủ, không gửi ra ngoài.</p>
      <p class="muted" x-show="busy && !file.days" role="status">Đang đọc file. Ảnh mất khoảng 5–10 giây…</p>
      <template x-if="file.days">
      <div>
        <template x-if="file.image"><div class="photo"><img :src="file.image" alt="Ảnh lịch trực vừa chọn"></div></template>
        <p class="msg" :class="unsure().length ? 'warn' : 'ok'" x-text="`Đọc được ${people().length} chỗ ghi tên. ${unsure().length ? `Còn ${unsure().length} chỗ tô vàng cần xem lại, chỗ để trống sẽ không được nạp.` : 'Không còn chỗ nào cần xem lại.'}`"></p>
        <p class="muted" x-show="file.notes.length" x-text="`Bỏ qua ghi chú: ${file.notes.join('; ')}`"></p>
        <label class="check"><input type="checkbox" x-model="file.only"> Chỉ hiện ngày cần xem lại</label>
        <div class="table"><table class="plan">
          <thead><tr><th>Ngày</th><template x-for="role in file.roles" :key="role"><th x-text="data.roles[role]"></th></template></tr></thead>
          <tbody><template x-for="d in file.days.filter((d) => !file.only || d.touched)" :key="d.date"><tr>
            <td x-text="dmy(d.date).slice(0, 5)"></td>
            <template x-for="role in file.roles" :key="role"><td><template x-for="(p, i) in d.roles[role] ?? []" :key="i"><div class="read">
              <template x-if="!p.edit"><span><span x-text="personName(p.employee_id)"></span> <button type="button" class="link" @click="p.edit = true" :aria-label="`Đổi ${personName(p.employee_id)} ngày ${dmy(d.date)}`">Đổi</button></span></template>
              <template x-if="p.edit"><label :class="{ warn: !p.sure }"><span x-text="p.text ? `Trong file: ${p.text}` : 'Có chữ nhưng không đọc được'"></span><select x-model="p.employee_id" @change="choose(role, p)"><option value="">Để trống</option><template x-for="e in able(d.date, p.employee_id)" :key="e.id"><option :value="e.id" :selected="e.id == p.employee_id" x-text="e.name"></option></template></select></label></template>
            </div></template></td></template>
          </tr></template></tbody>
        </table></div>
        <label class="check" x-show="file.filled && can('calendar.delete')"><input type="checkbox" x-model="file.replace"> <span x-text="`Thay người trực đã có trên web ở ${file.filled} ô có trong file`"></span></label>
        <p class="muted" x-show="file.filled && !file.replace" x-text="`${file.filled} ô đã có người trực trên web sẽ được giữ nguyên, chỉ điền ô còn trống.`"></p>
      </div>
      </template>
    </div>
    <footer><button type="button" class="alt" @click="$refs.import.close()" data-icon="dong">Đóng</button><button x-show="file.days" :disabled="busy || !chosen().length" data-icon="luu" x-text="`Nạp ${chosen().length} ca`"></button></footer>
  </form>
  </template>
</dialog>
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
      <p class="muted" x-show="groups.role === 'nurse'" x-text="`Chỉ hiện điều dưỡng và y sĩ. Mỗi người thuộc một nhóm, đã chọn thì không còn trong danh sách của nhóm khác. Còn ${choices().length} người chưa có nhóm.`"></p>
      <div class="table"><table class="plan">
        <thead><tr><th>Nhóm</th><th>Người 1</th><th>Người 2, nếu có</th><th>Người 3, nếu có</th><th></th></tr></thead>
        <tbody><template x-for="(g, i) in groups.list" :key="g.key"><tr><td x-text="`Nhóm ${i + 1}`"></td>
          <template x-for="k in [0, 1, 2]" :key="k"><td><select x-model="g.ids[k]" :aria-label="`Nhóm ${i + 1}, người ${k + 1}`"><option value="">-</option><template x-for="p in choices(g.ids[k])" :key="p.id"><option :value="p.id" :selected="p.id == g.ids[k]" x-text="p.left ? `${p.name} (nghỉ việc)` : p.name"></option></template></select></td></template>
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
