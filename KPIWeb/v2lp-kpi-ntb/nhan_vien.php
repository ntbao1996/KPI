<p role="group" aria-label="Cách xem">
  <button type="button" :class="{ alt: mode !== 'list' }" :aria-pressed="mode === 'list'" :disabled="busy" @click="show('list')" data-icon="ds">Danh sách</button>
  <button type="button" x-show="can('employees.import')" :class="{ alt: mode !== 'file' }" :aria-pressed="mode === 'file'" :disabled="busy" @click="show('file')" data-icon="nap" title="Nạp nhân viên từ API hoặc file">Nạp dữ liệu</button>
  <button type="button" x-show="can('employees.link')" :class="{ alt: mode !== 'map' }" :aria-pressed="mode === 'map'" :disabled="busy" @click="show('map')" data-icon="ghep" title="Ghép mã trên máy chấm công và tài khoản hệ thống khác với nhân viên">Ghép mã</button>
</p>
<div x-show="mode === 'list'">
<template x-if="data">
  <div>
    <p class="msg warn" x-show="data.unknown_codes.length"><span x-text="`${data.unknown_codes.length} mã có lượt chấm nhưng chưa biết của ai.`"></span> <button type="button" class="link" x-show="can('employees.link')" :disabled="busy" @click="m = { group: '', q: '' }; show('map')" data-icon="ghep" title="Ghép mã trên máy chấm công và tài khoản hệ thống khác với nhân viên">Ghép mã</button></p>
    <div class="panel">
      <div class="bar">
        <input type="search" x-model="f.q" placeholder="Tìm tên, mã, email" aria-label="Tìm nhân viên">
        <select x-model="f.dept" aria-label="Khoa phòng"><option value="">Mọi khoa phòng</option><template x-for="[name, count] in departments" :key="name"><option :value="name" :selected="name === f.dept" x-text="`${name} (${count})`"></option></template></select>
        <select x-model="f.show" aria-label="Tình trạng"><template x-for="[key, label] in Object.entries(data.filters)" :key="key"><option :value="key" :selected="key === f.show" x-text="label"></option></template></select>
        <span class="muted" x-text="rows.length === data.employees.length ? `${rows.length} người` : `${rows.length}/${data.employees.length} người`"></span>
        <span class="end"><button type="button" x-show="can('employees.edit')" :disabled="busy" @click="location.href = '?page=sua_nhan_vien'" data-icon="them" title="Thêm nhân viên">Thêm</button>
        <button type="button" class="alt" x-show="can('employees.edit')" :disabled="busy || chosen.length !== 1" @click="location.href = `?page=sua_nhan_vien&id=${chosen[0]}`" data-icon="sua" title="Sửa nhân viên đang chọn">Sửa</button>
        <button type="button" class="alt" x-show="can('employees.delete')" :disabled="busy || !chosen.length" @click="deleteChosen()" x-text="chosen.length ? `Xóa (${chosen.length})` : 'Xóa'" data-icon="xoa" title="Xóa các nhân viên đang chọn"></button></span>
      </div>
      <div class="table"><table>
        <thead><tr><th><input type="checkbox" aria-label="Chọn cả trang này" title="Chọn cả trang này" x-effect="$el.checked = allChosen(cut(rows, 'list').map((e) => e.id), chosen)" @change="chosen = choosePage(cut(rows, 'list').map((e) => e.id), chosen, $el.checked)"></th><th>Nhân viên</th><th>Mã chấm công</th><th>Khoa phòng</th><th>Chức danh</th><th>Lịch làm việc</th><th>Lượt/ngày</th><th>Người chấm ABC</th><th></th></tr></thead>
        <tbody>
          <template x-for="e in cut(rows, 'list')" :key="e.id">
            <tr>
              <td><input type="checkbox" :value="e.id" x-model.number="chosen" :aria-label="`Chọn ${e.name}`"></td>
              <td><a class="name" :href="can('employees.edit') ? `?page=sua_nhan_vien&id=${e.id}` : null" x-text="e.name || '(không tên)'"></a> <span :class="e.left ? 'tag error' : 'tag warn'" x-show="e.left_on" x-text="e.left ? 'Nghỉ việc' : `Làm đến ${dmy(e.left_on)}`" :title="`Ngày làm cuối cùng: ${dmy(e.left_on)}`"></span><div class="muted" x-text="[e.staff_code, e.job_title, e.email].filter(Boolean).join(', ')"></div></td>
              <td><span :class="{ 'tag warn': !e.code }" x-text="e.code ?? 'chưa có'"></span></td>
              <td x-text="e.department"></td><td x-text="e.group"></td>
              <td><span :class="{ 'tag warn': !e.has_schedule }" x-text="e.has_schedule ? 'đã xếp' : 'chưa có'"></span></td>
              <td x-text="e.daily_punches"></td><td x-text="e.evaluator"></td>
              <td><a x-show="can('employees.edit')" :href="`?page=sua_nhan_vien&id=${e.id}`" data-icon="sua">Sửa</a></td>
            </tr>
          </template>
          <tr x-show="!rows.length"><td></td><td colspan="8" x-text="data.employees.length ? 'Không có nhân viên phù hợp.' : 'Chưa có nhân viên. Thêm từng người, hoặc nạp từ API hay file.'"></td></tr>
        </tbody>
      </table></div>
<?php phan_trang('rows', 'list') ?>
    </div>
  </div>
</template>
</div>
<div x-show="mode === 'file'" x-cloak>
<div class="pair">
  <form class="row" x-show="data?.apis.length" @submit.prevent="previewStaff('fetch')">
    <h2>Tải từ API</h2>
    <label x-show="data?.apis.length > 1">Tải từ<select x-model="apiId"><option value="">Chọn API</option><template x-for="a in data?.apis ?? []" :key="a.id"><option :value="a.id" x-text="a.name"></option></template></select></label>
    <button :disabled="busy" data-icon="tai" title="Tải danh sách từ API để xem trước">Tải về</button>
  </form>
  <form class="row" x-ref="staff" @submit.prevent="previewStaff('import')">
    <h2>Nạp từ file</h2>
    <label>Excel .xlsx, JSON, CSV hoặc TXT, có cột manv và hovaten<input type="file" name="file" accept=".xlsx,.json,.csv,.txt,.tsv" required @change="staff = null"></label>
    <button :disabled="busy" data-icon="xem">Xem trước</button>
    <button type="button" class="alt" @click="template('/employees')" data-icon="mau" title="Tải file mẫu">File mẫu</button>
  </form>
</div>
<p class="muted">Chỉ lấy mã nhân viên, họ tên, giới tính, ngày sinh, điện thoại, email, chức danh nghề nghiệp. CCCD, địa chỉ, ngân hàng, bảo hiểm và sức khỏe không được lưu.</p>
<template x-if="staff">
  <div>
    <p x-text="staffSummary"></p>
    <p class="muted">Thông tin còn trống trên web sẽ được điền thêm. Chỗ khác nhau giữ theo web, trừ khi bạn đánh dấu để lấy theo danh sách nạp. Khoa phòng luôn giữ theo web.</p>
    <p class="muted" x-show="staffNew.length">Nên nạp khoa phòng trước để nhân viên mới có khoa phòng.</p>
    <div class="panel nopick">
    <div class="bar">
      <button type="button" class="alt" x-show="staffNew.length" :disabled="busy" @click="addAllNew()" x-text="allNew ? `Bỏ chọn (${staffNew.length})` : `Chọn hết (${staffNew.length})`" :data-icon="allNew ? 'bo_chon' : 'chon'" title="Chọn thêm mới mọi người web chưa có. Bấm Lưu thì mới ghi."></button>
      <span class="muted" x-text="`Sẽ lưu ${staffTotal} người`"></span>
      <button type="button" class="end" :disabled="busy || !staffTotal" @click="saveStaff()" data-icon="luu">Lưu</button>
      <button type="button" class="alt" :disabled="busy" @click="staff = null" data-icon="dong" title="Bỏ danh sách này, không lưu">Hủy</button>
    </div>
    <div class="table"><table>
      <thead><tr><th>Trong danh sách nạp</th><th>Nhân viên trên web</th><th x-show="staffDiffers">Khác nhau (web → danh sách nạp)</th></tr></thead>
      <tbody>
        <template x-for="r in cut((staff?.rows ?? []), 'staff')" :key="r.staff_code">
          <tr>
            <td><strong x-text="r.name"></strong><div class="muted" x-text="[r.staff_code, r.job_title, r.department].filter(Boolean).join(', ')"></div></td>
            <td>
              <span x-show="r.status === 'known'" x-text="`Trùng mã nhân viên${r.fills ? `, điền thêm ${r.fills} thông tin` : ''}`"></span>
              <template x-if="r.status !== 'known'"><div>
                <select :aria-label="`Nhân viên trên web của ${r.name}`" x-model="staffPeople[r.staff_code]"><option value="">Chưa lưu, chọn sau</option><option value="new">Thêm nhân viên mới</option><template x-for="e in staff?.free ?? []" :key="e.id"><option :value="e.id" :selected="e.id == staffPeople[r.staff_code]" x-text="e.name"></option></template></select>
                <div :class="r.status === 'name' || staffPeople[r.staff_code] ? 'muted' : 'warn'" x-show="staffPeople[r.staff_code] !== 'new'" x-text="STATUS[r.status]"></div>
              </div></template>
            </td>
            <td x-show="staffDiffers"><template x-for="[field, d] in Object.entries(r.differences)" :key="field"><div>
              <template x-if="field === 'department'"><span class="muted" x-text="`${FIELDS[field]}: ${d.ours} → ${d.theirs} (giữ theo web)`"></span></template>
              <template x-if="field !== 'department'"><div><input type="checkbox" :value="`${r.staff_code} ${field}`" x-model="staffFields" :aria-label="`Lấy ${FIELDS[field]} của ${r.name} theo danh sách nạp`"> <span x-text="`${FIELDS[field]}: ${shown(field, d.ours)} → ${shown(field, d.theirs)}`"></span></div></template>
            </div></template></td>
          </tr>
        </template>
      </tbody>
    </table></div>
<?php phan_trang('(staff?.rows ?? [])', 'staff') ?>
    </div>
    <details x-show="staff.missing.length"><summary x-text="`${staff.missing.length} nhân viên trên web chưa khớp với ai trong danh sách nạp (được giữ nguyên)`"></summary><p x-text="staff.missing.join(', ')"></p></details>
  </div>
</template>
</div>
<div x-show="mode === 'map'" x-cloak>
<form class="row" x-ref="file" @submit.prevent="importFile()">
  <label>File tài khoản của hệ thống khác (Excel .xlsx, JSON, CSV hoặc TXT), có cột manguoidung<input type="file" name="file" accept=".xlsx,.json,.csv,.txt,.tsv" required></label>
  <button :disabled="busy" data-icon="nap">Nạp file</button>
  <button type="button" class="alt" @click="template('/employee-links')" data-icon="mau" title="Tải file mẫu">File mẫu</button>
</form>
<template x-if="map">
  <div>
    <p class="muted" x-text="map.loaded_at ? `Nạp gần nhất ${hms(map.loaded_at)} ${dmy(map.loaded_at)}. Mật khẩu, chữ ký, vân tay và thông tin liên hệ trong file không được lưu.` : 'Chưa nạp danh sách nào. Mã trên máy chấm công tự có khi tải máy.'"></p>
    <p role="group" aria-label="Nhóm">
      <template x-for="[key, label] in Object.entries(map.groups)" :key="key"><button type="button" :class="{ alt: map.group !== key }" :aria-pressed="map.group === key" :disabled="busy" @click="m.q = ''; loadMap(key)" x-text="`${label} (${map.counts[key]})`" :data-icon="({ suggested: 'duyet', codes: 'tim', no_code: 'nguoi', external: 'mau', linked: 'ghep', ignored: 'chan' })[key]"></button></template>
    </p>
    <form class="row" @submit.prevent="loadMap(map.group)">
      <label>Tên, tên đăng nhập, mã nhân viên hoặc mã chấm công<input x-model="m.q" maxlength="150"></label>
      <button :disabled="busy" data-icon="tim">Tìm</button>
    </form>
    <p class="muted" x-text="HINTS[map.group] + (map.total > map.rows.length ? ` Đang hiện ${map.rows.length}/${map.total} dòng, hãy tìm để thu hẹp.` : '')"></p>
    <p x-show="picks && map.rows.length">
      <button type="button" class="alt" :disabled="busy" @click="pickAll()" x-text="allPicked ? 'Bỏ chọn' : 'Chọn hết'" :data-icon="allPicked ? 'bo_chon' : 'chon'"></button>
      <button type="button" x-show="map.group === 'suggested'" :disabled="busy || !picked.length" @click="linkPicked()" x-text="`Ghép (${picked.length})`" data-icon="ghep" title="Xác nhận ghép các dòng đang chọn"></button>
      <button type="button" x-show="['codes', 'external'].includes(map.group) && can('employees.edit')" :disabled="busy || !picked.length" @click="addPicked()" x-text="`Thêm (${picked.length})`" data-icon="them" title="Thêm người đang chọn vào danh sách nhân viên"></button>
      <button type="button" class="alt" x-show="map.group === 'external'" :disabled="busy || !picked.length" @click="ignorePicked(true)" data-icon="chan" title="Người này không chấm công">Bỏ qua</button>
      <button type="button" x-show="map.group === 'ignored'" :disabled="busy || !picked.length" @click="ignorePicked(false)" data-icon="lui" title="Đưa trở lại danh sách chưa ghép">Khôi phục</button>
      <button type="button" class="alt" x-show="['external', 'ignored'].includes(map.group)" :disabled="busy || !picked.length" @click="deletePicked()" x-text="`Xóa (${picked.length})`" data-icon="xoa" title="Xóa người đang chọn khỏi danh sách đã nạp"></button>
      <button type="button" class="alt" x-show="map.group === 'external'" :disabled="busy" @click="deleteAll()" data-icon="xoa" title="Xóa hết người chưa ghép">Xóa hết</button>
    </p>
    <div class="table"><table>
      <thead><tr><th x-show="picks"></th><th x-show="!['external', 'ignored', 'no_code'].includes(map.group)">Trên máy chấm công</th><th x-show="map.group !== 'codes'">Ở hệ thống khác</th><th x-show="['suggested', 'no_code', 'linked'].includes(map.group)">Nhân viên</th><th x-show="map.group === 'linked'">Khác nhau</th><th x-show="map.group !== 'ignored'"></th></tr></thead>
      <tbody>
        <template x-for="r in cut(map.rows, 'map')" :key="`${map.group}-${r.id}`">
          <tr>
            <td x-show="picks"><input type="checkbox" :value="r.id" x-model.number="picked" :aria-label="`Chọn ${rowName(r)}`"></td>
            <td x-show="!['external', 'ignored', 'no_code'].includes(map.group)"><template x-if="r.code"><div>
              <span x-text="`Mã ${r.code}${r.device_name ? `, ${r.device_name}` : ', máy chưa có tên'}`"></span>
              <div class="muted" x-text="r.punches ? `${r.punches} lượt, gần nhất ${dmy(r.last_at)} ${hms(r.last_at)}` : 'Chưa có lượt chấm'"></div>
              <div class="warn" x-show="r.other_name">Tên trên máy khác tên nhân viên</div>
              <button type="button" class="link" x-show="map.group === 'linked'" :disabled="busy" @click="unlink(r, 'code')" data-icon="go">Gỡ mã</button>
            </div></template></td>
            <td x-show="map.group !== 'codes'"><template x-if="r.person"><div>
              <span x-text="r.person.name"></span> <span class="muted" x-text="about(r.person)"></span>
              <div class="error" x-show="r.person.is_locked">Tài khoản đã khóa</div><div class="warn" x-show="r.person.gone">Không có trong lần nạp gần nhất</div>
              <button type="button" class="link" x-show="map.group === 'linked'" :disabled="busy" @click="unlink(r, 'external')" data-icon="go">Bỏ ghép</button>
            </div></template></td>
            <td x-show="['suggested', 'no_code', 'linked'].includes(map.group)"><template x-if="r.employee"><div>
              <span x-text="r.employee.name"></span>
              <div class="muted" x-text="[r.employee.staff_code, r.employee.position, r.employee.department].filter(Boolean).join(', ')"></div>
            </div></template></td>
            <td x-show="map.group === 'linked'"><template x-for="[field, d] in Object.entries(r.differences)" :key="field"><div>
              <span x-text="`${FIELDS[field]}: ${d.ours || '(trống)'} → ${d.theirs}`"></span> <button type="button" class="link" x-show="can('employees.edit')" :disabled="busy" @click="apply(r, field)" data-icon="tai" title="Lấy theo hệ thống kia">Cập nhật</button>
            </div></template></td>
            <td x-show="map.group !== 'ignored'">
              <template x-if="map.group === 'suggested'"><button type="button" :disabled="busy" @click="link([[r.employee.id, r.id]])" data-icon="ghep" title="Đúng người này, ghép">Ghép</button></template>
              <template x-if="['codes', 'external'].includes(map.group)"><select :aria-label="`Ghép ${rowName(r)} với`" :disabled="busy" @change="choose(r, $event.target)"><option value="">Của nhân viên…</option><template x-for="e in map.free" :key="e.id"><option :value="e.id" x-text="e.name + (e.code ? `, mã ${e.code}` : '')"></option></template></select></template>
              <template x-if="map.group === 'no_code' && r.employee"><button type="button" class="alt" :disabled="busy" @click="find(r.employee)" data-icon="tim" title="Tìm mã của người này trên máy chấm công">Tìm mã</button></template>
            </td>
          </tr>
        </template>
        <tr x-show="!map.rows.length"><td colspan="6">Không có ai.</td></tr>
      </tbody>
    </table></div>
<?php phan_trang('map.rows', 'map') ?>
  </div>
</template>
</div>
