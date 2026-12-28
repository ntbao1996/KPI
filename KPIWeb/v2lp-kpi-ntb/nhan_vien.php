<p role="group" aria-label="Cách xem">
  <button type="button" :class="{ alt: mode !== 'list' }" :aria-pressed="mode === 'list'" :disabled="busy" @click="show('list')">Danh sách</button>
  <button type="button" :class="{ alt: mode !== 'map' }" :aria-pressed="mode === 'map'" :disabled="busy" @click="show('map')">Ánh xạ hệ thống khác</button>
</p>
<div x-show="mode === 'list'">
<template x-if="data">
  <div>
    <template x-if="data.unknown_codes.length">
      <details class="msg warn" :open="f.show === 'unidentified'">
        <summary x-text="`${data.unknown_codes.length} mã có lượt chấm nhưng chưa biết của ai`"></summary>
        <p>Mở nhân viên tương ứng rồi điền mã vào ô "Mã chấm công".</p>
        <ul><template x-for="u in data.unknown_codes" :key="u.code"><li x-text="`Mã ${u.code}${u.name ? ', tên trên máy: ' + u.name : ''}, ${u.total} lượt, gần nhất ${dmy(u.last_at)} ${hms(u.last_at)}`"></li></template></ul>
      </details>
    </template>
    <form class="row" @submit.prevent="load()">
      <label>Mã hoặc tên<input x-model="f.q"></label>
      <label>Hiện<select x-model="f.show"><template x-for="[key, label] in Object.entries(data.filters)" :key="key"><option :value="key" :selected="key === f.show" x-text="label"></option></template></select></label>
      <button>Xem</button>
    </form>
    <p class="muted"><span x-text="`${data.employees.length} người.`"></span> <a href="?page=don_vi">Số lượt chấm theo đơn vị</a></p>
    <div class="table"><table>
      <thead><tr><th>Mã chấm công</th><th>Tên</th><th>Khoa/phòng</th><th>Nhóm</th><th>Lượt/ngày</th><th>Người chấm ABC</th><th></th></tr></thead>
      <tbody>
        <template x-for="e in data.employees" :key="e.id">
          <tr>
            <td><span :class="{ muted: !e.code }" x-text="e.code ?? 'chưa có'"></span></td>
            <td><span x-text="e.name || '(không tên)'"></span> <span class="muted" x-show="e.left_on" x-text="`nghỉ từ sau ${dmy(e.left_on)}`"></span></td>
            <td x-text="e.department"></td><td x-text="e.group"></td><td x-text="e.daily_punches"></td><td x-text="e.evaluator"></td>
            <td><a :href="`?page=sua_nhan_vien&id=${e.id}`">Sửa</a></td>
          </tr>
        </template>
        <tr x-show="!data.employees.length"><td colspan="7">Không có nhân viên phù hợp.</td></tr>
      </tbody>
    </table></div>
  </div>
</template>
</div>
<div x-show="mode === 'map'" x-cloak>
<form class="row" x-ref="file" @submit.prevent="importFile()">
  <label>File danh sách người dùng (Excel .xlsx, JSON, CSV hoặc TXT)<input type="file" name="file" accept=".xlsx,.json,.csv,.txt,.tsv" required></label>
  <button :disabled="busy">Nạp từ file</button>
</form>
<template x-if="map">
  <div>
    <p class="muted" x-text="map.loaded_at ? `Nạp gần nhất ${hms(map.loaded_at)} ${dmy(map.loaded_at)}. Mật khẩu, chữ ký, vân tay và thông tin liên hệ trong file không được lưu.` : 'Chưa nạp danh sách nào.'"></p>
    <p role="group" aria-label="Nhóm">
      <template x-for="[key, label] in Object.entries(map.groups)" :key="key"><button type="button" :class="{ alt: map.group !== key }" :aria-pressed="map.group === key" :disabled="busy" @click="m.q = ''; loadMap(key)" x-text="`${label} (${map.counts[key]})`"></button></template>
    </p>
    <form class="row" @submit.prevent="loadMap(map.group)">
      <label>Tên, tên đăng nhập hoặc mã NV<input x-model="m.q" maxlength="150"></label>
      <button :disabled="busy">Tìm</button>
    </form>
    <p class="muted" x-text="HINTS[map.group] + (map.total > map.rows.length ? ` Đang hiện ${map.rows.length}/${map.total} người, hãy tìm để thu hẹp.` : '')"></p>
    <p x-show="picks && map.rows.length">
      <button type="button" class="alt" :disabled="busy" @click="pickAll()" x-text="allPicked ? 'Bỏ chọn hết' : 'Chọn hết'"></button>
      <button type="button" x-show="map.group === 'suggested'" :disabled="busy || !picked.length" @click="linkPicked()" x-text="`Xác nhận ghép ${picked.length} người`"></button>
      <button type="button" x-show="map.group === 'external'" :disabled="busy || !picked.length" @click="addPicked()" x-text="`Thêm ${picked.length} người vào nhân viên`"></button>
      <button type="button" class="alt" x-show="map.group === 'external'" :disabled="busy || !picked.length" @click="ignorePicked(true)">Không chấm công</button>
      <button type="button" x-show="map.group === 'ignored'" :disabled="busy || !picked.length" @click="ignorePicked(false)">Đưa trở lại danh sách</button>
      <button type="button" class="alt" :disabled="busy || !picked.length" @click="deletePicked()" x-text="`Xóa ${picked.length} người`"></button>
      <button type="button" class="alt" x-show="map.group !== 'ignored'" :disabled="busy" @click="deleteAll()">Xóa hết người chưa ghép</button>
    </p>
    <div class="table"><table>
      <thead><tr><th x-show="picks"></th><th x-show="map.group !== 'missing'">Người ở hệ thống kia</th><th x-show="!['external', 'ignored'].includes(map.group)">Nhân viên trên web</th><th x-show="map.group === 'linked'">Khác nhau</th><th x-show="map.group !== 'ignored'"></th></tr></thead>
      <tbody>
        <template x-for="r in map.rows" :key="`${map.group}-${r.person?.id ?? r.employee.id}`">
          <tr>
            <td x-show="picks"><input type="checkbox" :value="r.person?.id" x-model.number="picked" :aria-label="`Chọn ${r.person?.name}`"></td>
            <td x-show="map.group !== 'missing'"><template x-if="r.person"><div>
              <span x-text="r.person.name"></span> <span class="muted" x-text="about(r.person)"></span>
              <div class="error" x-show="r.person.is_locked">Tài khoản đã khóa</div><div class="warn" x-show="r.person.gone">Không có trong lần nạp gần nhất</div>
            </div></template></td>
            <td x-show="!['external', 'ignored'].includes(map.group)"><template x-if="r.employee"><div>
              <span x-text="label(r.employee)"></span>
              <div class="muted" x-show="r.employee.from_device" x-text="`Tải từ máy chấm công, ${r.employee.punches ?? 0} lượt${r.employee.last_at ? `, gần nhất ${dmy(r.employee.last_at)} ${hms(r.employee.last_at)}` : ''}`"></div>
              <div class="muted" x-show="!r.employee.from_device" x-text="[r.employee.code ? `mã chấm công ${r.employee.code}` : 'chưa có mã chấm công', r.employee.position, r.employee.department].filter(Boolean).join(', ')"></div>
            </div></template></td>
            <td x-show="map.group === 'linked'"><template x-for="[field, d] in Object.entries(r.differences ?? {})" :key="field"><div>
              <span x-text="`${FIELDS[field]}: ${d.ours || '(trống)'} → ${d.theirs}`"></span> <button type="button" class="link" :disabled="busy" @click="apply(r, field)">Lấy theo hệ thống kia</button>
            </div></template><div class="muted" x-text="r.by && `${r.by} ghép lúc ${r.at.slice(11)} ${dmy(r.at)}`"></div></td>
            <td x-show="map.group !== 'ignored'">
              <template x-if="map.group === 'missing' && r.employee"><div>
                <template x-if="r.employee.from_device && map.no_code.length"><select :aria-label="`Gắn mã ${r.employee.code} cho`" :disabled="busy" @change="assignCode(r.employee, $event.target)"><option value="">Gắn mã cho…</option><template x-for="e in map.no_code" :key="e.id"><option :value="e.id" x-text="e.name"></option></template></select></template>
                <button type="button" class="alt" :disabled="busy" @click="find(r.employee)">Tìm ở hệ thống kia</button>
              </div></template>
              <template x-if="map.group === 'suggested'"><button type="button" :disabled="busy" @click="link([[r.employee.id, r.person.id]])">Đúng, ghép</button></template>
              <template x-if="map.group === 'external' && r.person"><select :aria-label="`Ghép ${r.person?.name} với`" :disabled="busy" @change="choose(r.person, $event.target)"><option value="">Ghép với…</option><template x-for="e in map.free" :key="e.id"><option :value="e.id" x-text="label(e) + (e.from_device ? ` (${e.punches ?? 0} lượt)` : '')"></option></template></select></template>
              <template x-if="map.group === 'linked'"><button type="button" class="alt" :disabled="busy" @click="unlink(r)">Bỏ ghép</button></template>
            </td>
          </tr>
        </template>
        <tr x-show="!map.rows.length"><td colspan="5">Không có ai.</td></tr>
      </tbody>
    </table></div>
  </div>
</template>
</div>
