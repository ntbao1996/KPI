<p role="group" aria-label="Cách xem">
  <button type="button" :class="{ alt: mode !== 'list' }" :aria-pressed="mode === 'list'" :disabled="busy" @click="show('list')">Danh sách</button>
  <button type="button" :class="{ alt: mode !== 'file' }" :aria-pressed="mode === 'file'" :disabled="busy" @click="show('file')">Nạp file nhân sự</button>
  <button type="button" :class="{ alt: mode !== 'map' }" :aria-pressed="mode === 'map'" :disabled="busy" @click="show('map')">Ánh xạ tài khoản</button>
</p>
<div x-show="mode === 'list'">
<template x-if="data">
  <div>
    <template x-if="data.unknown_codes.length">
      <details class="msg warn">
        <summary x-text="`${data.unknown_codes.length} mã có lượt chấm nhưng chưa biết của ai`"></summary>
        <p><button type="button" class="link" :disabled="busy" @click="m = { group: 'codes', q: '' }; show('map')">Ghép các mã này với nhân viên</button></p>
        <ul><template x-for="u in data.unknown_codes" :key="u.code"><li x-text="`Mã ${u.code}${u.name ? ', tên trên máy: ' + u.name : ''}, ${u.total} lượt, gần nhất ${dmy(u.last_at)} ${hms(u.last_at)}`"></li></template></ul>
      </details>
    </template>
    <form class="row" @submit.prevent="load()">
      <label>Mã chấm công, mã nhân viên hoặc tên<input x-model="f.q"></label>
      <label>Hiện<select x-model="f.show"><template x-for="[key, label] in Object.entries(data.filters)" :key="key"><option :value="key" :selected="key === f.show" x-text="label"></option></template></select></label>
      <button>Xem</button>
    </form>
    <p class="muted"><span x-text="`${data.employees.length} người.`"></span> <a href="?page=don_vi">Khoa/phòng và số lượt chấm</a></p>
    <div class="table"><table>
      <thead><tr><th>Mã chấm công</th><th>Mã nhân viên</th><th>Tên</th><th>Khoa/phòng</th><th>Nhóm</th><th>Lượt/ngày</th><th>Người chấm ABC</th><th></th></tr></thead>
      <tbody>
        <template x-for="e in data.employees" :key="e.id">
          <tr>
            <td><span :class="{ muted: !e.code }" x-text="e.code ?? 'chưa có'"></span></td>
            <td x-text="e.staff_code ?? ''"></td>
            <td><span x-text="e.name || '(không tên)'"></span> <span class="muted" x-show="e.left_on" x-text="`nghỉ từ sau ${dmy(e.left_on)}`"></span></td>
            <td x-text="e.department"></td><td x-text="e.group"></td><td x-text="e.daily_punches"></td><td x-text="e.evaluator"></td>
            <td><a :href="`?page=sua_nhan_vien&id=${e.id}`">Sửa</a></td>
          </tr>
        </template>
        <tr x-show="!data.employees.length"><td colspan="8">Không có nhân viên phù hợp.</td></tr>
      </tbody>
    </table></div>
  </div>
</template>
</div>
<div x-show="mode === 'file'" x-cloak>
<form class="row" x-ref="staff" @submit.prevent="previewStaff('import')">
  <label>File nhân sự (Excel .xlsx, JSON, CSV hoặc TXT), có cột manv và hovaten<input type="file" name="file" accept=".xlsx,.json,.csv,.txt,.tsv" required @change="staff = null"></label>
  <button :disabled="busy">Xem trước</button>
  <button type="button" class="alt" @click="template('/employees')">Tải file mẫu</button>
  <label x-show="data?.apis.length > 1">Tải từ<select x-model="apiId"><option value="">Chọn API</option><template x-for="a in data?.apis ?? []" :key="a.id"><option :value="a.id" x-text="a.name"></option></template></select></label>
  <button type="button" x-show="data?.apis.length" :disabled="busy" @click="previewStaff('fetch')">Tải từ API</button>
</form>
<p class="muted">Chỉ lấy mã nhân viên, họ tên, giới tính, ngày sinh, điện thoại, email, chức danh. CCCD, địa chỉ, ngân hàng, bảo hiểm và sức khỏe không được lưu.</p>
<template x-if="staff">
  <div>
    <p x-text="staffSummary"></p>
    <p class="muted">Chỗ còn trống trên web sẽ được điền thêm. Chỗ khác nhau giữ theo web, trừ khi bạn đánh dấu để lấy theo danh sách nạp. Khoa/phòng luôn giữ theo web.</p>
    <p><button type="button" :disabled="busy" @click="saveStaff()">Lưu</button> <button type="button" class="alt" :disabled="busy" @click="staff = null">Bỏ</button></p>
    <div class="table"><table>
      <thead><tr><th>Trong danh sách nạp</th><th>Nhân viên trên web</th><th>Khác nhau (web → danh sách nạp)</th></tr></thead>
      <tbody>
        <template x-for="r in staff.rows" :key="r.staff_code">
          <tr>
            <td><span x-text="r.name"></span><div class="muted" x-text="[r.staff_code, r.job_title, r.department].filter(Boolean).join(', ')"></div></td>
            <td>
              <span x-show="r.status === 'known'" x-text="`Trùng mã nhân viên${r.fills ? `, điền thêm ${r.fills} thông tin` : ''}`"></span>
              <template x-if="r.status !== 'known'"><div>
                <select :aria-label="`Nhân viên trên web của ${r.name}`" x-model="staffPeople[r.staff_code]"><option value="">Chưa lưu, chọn sau</option><option value="new">Thêm nhân viên mới</option><template x-for="e in staff.free" :key="e.id"><option :value="e.id" :selected="e.id == staffPeople[r.staff_code]" x-text="e.name"></option></template></select>
                <div :class="r.status === 'name' ? 'muted' : 'warn'" x-text="STATUS[r.status]"></div>
              </div></template>
            </td>
            <td><template x-for="[field, d] in Object.entries(r.differences)" :key="field"><div>
              <template x-if="field === 'department'"><span class="muted" x-text="`${FIELDS[field]}: ${d.ours} → ${d.theirs} (giữ theo web)`"></span></template>
              <template x-if="field !== 'department'"><div><input type="checkbox" :value="`${r.staff_code} ${field}`" x-model="staffFields" :aria-label="`Lấy ${FIELDS[field]} của ${r.name} theo danh sách nạp`"> <span x-text="`${FIELDS[field]}: ${shown(field, d.ours)} → ${shown(field, d.theirs)}`"></span></div></template>
            </div></template></td>
          </tr>
        </template>
      </tbody>
    </table></div>
    <details x-show="staff.missing.length"><summary x-text="`${staff.missing.length} nhân viên trên web chưa khớp với ai trong danh sách nạp (được giữ nguyên)`"></summary><p x-text="staff.missing.join(', ')"></p></details>
  </div>
</template>
</div>
<div x-show="mode === 'map'" x-cloak>
<form class="row" x-ref="file" @submit.prevent="importFile()">
  <label>File tài khoản của hệ thống khác (Excel .xlsx, JSON, CSV hoặc TXT), có cột manguoidung<input type="file" name="file" accept=".xlsx,.json,.csv,.txt,.tsv" required></label>
  <button :disabled="busy">Nạp từ file</button>
  <button type="button" class="alt" @click="template('/employee-links')">Tải file mẫu</button>
</form>
<template x-if="map">
  <div>
    <p class="muted" x-text="map.loaded_at ? `Nạp gần nhất ${hms(map.loaded_at)} ${dmy(map.loaded_at)}. Mật khẩu, chữ ký, vân tay và thông tin liên hệ trong file không được lưu.` : 'Chưa nạp danh sách nào. Mã trên máy chấm công tự có khi tải máy.'"></p>
    <p role="group" aria-label="Nhóm">
      <template x-for="[key, label] in Object.entries(map.groups)" :key="key"><button type="button" :class="{ alt: map.group !== key }" :aria-pressed="map.group === key" :disabled="busy" @click="m.q = ''; loadMap(key)" x-text="`${label} (${map.counts[key]})`"></button></template>
    </p>
    <form class="row" @submit.prevent="loadMap(map.group)">
      <label>Tên, tên đăng nhập, mã nhân viên hoặc mã chấm công<input x-model="m.q" maxlength="150"></label>
      <button :disabled="busy">Tìm</button>
    </form>
    <p class="muted" x-text="HINTS[map.group] + (map.total > map.rows.length ? ` Đang hiện ${map.rows.length}/${map.total} dòng, hãy tìm để thu hẹp.` : '')"></p>
    <p x-show="picks && map.rows.length">
      <button type="button" class="alt" :disabled="busy" @click="pickAll()" x-text="allPicked ? 'Bỏ chọn hết' : 'Chọn hết'"></button>
      <button type="button" x-show="map.group === 'suggested'" :disabled="busy || !picked.length" @click="linkPicked()" x-text="`Xác nhận ghép ${picked.length} dòng`"></button>
      <button type="button" x-show="['codes', 'external'].includes(map.group)" :disabled="busy || !picked.length" @click="addPicked()" x-text="`Thêm ${picked.length} người vào nhân viên`"></button>
      <button type="button" class="alt" x-show="map.group === 'external'" :disabled="busy || !picked.length" @click="ignorePicked(true)">Không chấm công</button>
      <button type="button" x-show="map.group === 'ignored'" :disabled="busy || !picked.length" @click="ignorePicked(false)">Đưa trở lại danh sách</button>
      <button type="button" class="alt" x-show="['external', 'ignored'].includes(map.group)" :disabled="busy || !picked.length" @click="deletePicked()" x-text="`Xóa ${picked.length} người`"></button>
      <button type="button" class="alt" x-show="map.group === 'external'" :disabled="busy" @click="deleteAll()">Xóa hết người chưa ghép</button>
    </p>
    <div class="table"><table>
      <thead><tr><th x-show="picks"></th><th x-show="!['external', 'ignored', 'no_code'].includes(map.group)">Trên máy chấm công</th><th x-show="map.group !== 'codes'">Ở hệ thống khác</th><th x-show="['suggested', 'no_code', 'linked'].includes(map.group)">Nhân viên</th><th x-show="map.group === 'linked'">Khác nhau</th><th x-show="map.group !== 'ignored'"></th></tr></thead>
      <tbody>
        <template x-for="r in map.rows" :key="`${map.group}-${r.id}`">
          <tr>
            <td x-show="picks"><input type="checkbox" :value="r.id" x-model.number="picked" :aria-label="`Chọn ${rowName(r)}`"></td>
            <td x-show="!['external', 'ignored', 'no_code'].includes(map.group)"><template x-if="r.code"><div>
              <span x-text="`Mã ${r.code}${r.device_name ? `, ${r.device_name}` : ', máy chưa có tên'}`"></span>
              <div class="muted" x-text="r.punches ? `${r.punches} lượt, gần nhất ${dmy(r.last_at)} ${hms(r.last_at)}` : 'Chưa có lượt chấm'"></div>
              <div class="warn" x-show="r.other_name">Tên trên máy khác tên nhân viên</div>
              <button type="button" class="link" x-show="map.group === 'linked'" :disabled="busy" @click="unlink(r, 'code')">Gỡ mã</button>
            </div></template></td>
            <td x-show="map.group !== 'codes'"><template x-if="r.person"><div>
              <span x-text="r.person.name"></span> <span class="muted" x-text="about(r.person)"></span>
              <div class="error" x-show="r.person.is_locked">Tài khoản đã khóa</div><div class="warn" x-show="r.person.gone">Không có trong lần nạp gần nhất</div>
              <button type="button" class="link" x-show="map.group === 'linked'" :disabled="busy" @click="unlink(r, 'external')">Bỏ ghép</button>
            </div></template></td>
            <td x-show="['suggested', 'no_code', 'linked'].includes(map.group)"><template x-if="r.employee"><div>
              <span x-text="r.employee.name"></span>
              <div class="muted" x-text="[r.employee.staff_code, r.employee.position, r.employee.department].filter(Boolean).join(', ')"></div>
            </div></template></td>
            <td x-show="map.group === 'linked'"><template x-for="[field, d] in Object.entries(r.differences)" :key="field"><div>
              <span x-text="`${FIELDS[field]}: ${d.ours || '(trống)'} → ${d.theirs}`"></span> <button type="button" class="link" :disabled="busy" @click="apply(r, field)">Lấy theo hệ thống kia</button>
            </div></template></td>
            <td x-show="map.group !== 'ignored'">
              <template x-if="map.group === 'suggested'"><button type="button" :disabled="busy" @click="link([[r.employee.id, r.id]])">Đúng, ghép</button></template>
              <template x-if="['codes', 'external'].includes(map.group)"><select :aria-label="`Ghép ${rowName(r)} với`" :disabled="busy" @change="choose(r, $event.target)"><option value="">Của nhân viên…</option><template x-for="e in map.free" :key="e.id"><option :value="e.id" x-text="e.name + (e.code ? `, mã ${e.code}` : '')"></option></template></select></template>
              <template x-if="map.group === 'no_code' && r.employee"><button type="button" class="alt" :disabled="busy" @click="find(r.employee)">Tìm mã trên máy</button></template>
            </td>
          </tr>
        </template>
        <tr x-show="!map.rows.length"><td colspan="6">Không có ai.</td></tr>
      </tbody>
    </table></div>
  </div>
</template>
</div>
