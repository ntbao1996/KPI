<div class="msg warn" x-show="issued" x-cloak role="status">
  Mật khẩu tạm của <strong x-text="issued?.username"></strong>: <code x-text="issued?.temporary_password"></code>. Chỉ hiện một lần, hãy ghi lại rồi đưa cho người dùng.
  <button type="button" class="alt" @click="issued = null" data-icon="duyet">Đã ghi</button>
</div>
<template x-if="data">
  <p role="group" aria-label="Cách xem">
    <button type="button" :class="{ alt: tab !== 'list' }" :aria-pressed="tab === 'list'" @click="show('list')" data-icon="ds">Danh sách</button>
    <button type="button" :class="{ alt: tab !== 'wait' }" :aria-pressed="tab === 'wait'" @click="show('wait')" x-text="`Chờ duyệt (${data.proposals.length})`" data-icon="cho" title="Nhân viên chưa có tài khoản"></button>
  </p>
</template>
<template x-if="data && tab === 'wait'">
  <div class="panel">
    <div class="bar">
      <span><strong>Mật khẩu chung:</strong> <span class="tag" :class="{ warn: !data.has_default_password }" x-text="data.has_default_password ? 'đã đặt' : 'chưa đặt, chưa duyệt được'"></span></span>
      <button type="button" class="alt" x-show="data.has_default_password && !changing" @click="changing = true" data-icon="sua" title="Đặt mật khẩu chung khác">Đổi</button>
      <span class="muted">Người được duyệt phải đổi mật khẩu ở lần đăng nhập đầu, trong 7 ngày.</span>
    </div>
    <form class="row" x-show="changing || !data.has_default_password" @submit.prevent="saveDefault()">
      <label>Mật khẩu chung<span class="secret" x-data="{ shown: false }" @submit.window="shown = false"><input type="password" :type="shown ? 'text' : 'password'" x-model="shared.password" required minlength="10" maxlength="72" autocomplete="new-password" :placeholder="data.has_default_password ? 'đã đặt, gõ để đổi' : 'chưa đặt'"><button type="button" class="link" @click="shown = !shown" x-text="shown ? 'Ẩn' : 'Xem'" :data-icon="shown ? 'an' : 'xem'" :title="shown ? 'Ẩn mật khẩu' : 'Xem mật khẩu đang gõ'" data-icon="xem">Xem</button></span></label>
      <label>Gõ lại<span class="secret" x-data="{ shown: false }" @submit.window="shown = false"><input type="password" :type="shown ? 'text' : 'password'" x-model="shared.password_confirmation" required maxlength="72" autocomplete="new-password"><button type="button" class="link" @click="shown = !shown" x-text="shown ? 'Ẩn' : 'Xem'" :data-icon="shown ? 'an' : 'xem'" :title="shown ? 'Ẩn mật khẩu' : 'Xem mật khẩu đang gõ'" data-icon="xem">Xem</button></span></label>
      <button :disabled="busy" data-icon="luu" title="Đặt mật khẩu chung cho tài khoản được duyệt">Lưu</button>
      <button type="button" class="alt" x-show="data.has_default_password" @click="changing = false" data-icon="dong">Hủy</button>
    </form>
    <div class="bar split">
      <input type="search" x-model="w.q" placeholder="Tìm tên, mã nhân viên" aria-label="Tìm nhân viên chờ duyệt">
      <select x-model="w.dept" aria-label="Khoa phòng"><option value="">Mọi khoa phòng</option><template x-for="d in departments" :key="d"><option :value="d" x-text="d"></option></template></select>
      <span class="muted" x-text="`${waiting.length}/${data.proposals.length} người`"></span>
      <span class="end"><button type="button" class="alt" :disabled="busy || !waiting.length" @click="picked = picked.length ? [] : waiting.map((p) => p.id)" x-text="picked.length ? 'Bỏ chọn' : 'Chọn hết'" :data-icon="picked.length ? 'bo_chon' : 'chon'" title="Chọn mọi người đang lọc"></button>
      <button type="button" :disabled="busy || !picked.length || !data.has_default_password" @click="approve()" x-text="`Duyệt (${picked.length})`" data-icon="duyet" title="Tạo tài khoản cho người đang chọn"></button></span>
    </div>
    <div class="table"><table>
      <thead><tr><th><input type="checkbox" aria-label="Chọn cả trang này" title="Chọn cả trang này" x-effect="$el.checked = allChosen(cut(waiting, 'wait').map((p) => p.id), picked)" @change="picked = choosePage(cut(waiting, 'wait').map((p) => p.id), picked, $el.checked)"></th><th>Nhân viên</th><th>Khoa phòng</th><th>Tên đăng nhập đề xuất</th></tr></thead>
      <tbody>
        <template x-for="p in cut(waiting, 'wait')" :key="p.id">
          <tr><td><input type="checkbox" :value="p.id" x-model.number="picked" :aria-label="`Chọn ${p.name}`"></td>
            <td><strong x-text="p.name"></strong><div class="muted" x-text="[p.staff_code, p.job_title].filter(Boolean).join(', ')"></div></td><td x-text="p.department"></td><td x-text="p.username"></td></tr>
        </template>
        <tr x-show="!waiting.length"><td></td><td colspan="3" x-text="data.proposals.length ? 'Không có ai phù hợp.' : 'Ai cũng đã có tài khoản.'"></td></tr>
      </tbody>
    </table></div>
<?php phan_trang('waiting', 'wait') ?>
  </div>
</template>
<template x-if="data && tab === 'list'">
  <div class="panel nopick">
    <div class="bar">
      <input type="search" x-model="f.q" placeholder="Tìm tên, tên đăng nhập" aria-label="Tìm tài khoản">
      <select x-model="f.role" aria-label="Vai trò"><option value="">Mọi vai trò</option><template x-for="[key, label] in Object.entries(data.roles)" :key="key"><option :value="key" x-text="label"></option></template></select>
      <select x-model="f.state" aria-label="Trạng thái"><option value="">Mọi trạng thái</option><template x-for="[key, label] in Object.entries(STATES)" :key="key"><option :value="key" x-text="label"></option></template></select>
      <span class="muted" x-text="`${rows.length}/${data.accounts.length} tài khoản`"></span>
      <span class="end"><button type="button" :disabled="busy" @click="edit(null)" data-icon="them" title="Thêm tài khoản">Thêm</button></span>
    </div>
    <form class="row" x-ref="form" x-show="open" @submit.prevent="save()">
      <h2 class="wide" x-text="form.id ? `Sửa tài khoản ${form.username}` : 'Thêm tài khoản'"></h2>
      <label x-show="!form.id">Tên đăng nhập<input x-ref="username" x-model="form.username" :required="!form.id" maxlength="50" autocomplete="off" autocapitalize="none"></label>
      <label>Nhân viên<select x-model="form.employee_id" :required="form.role === 'employee'" @change="fillName()"><option value="">Không gắn</option><template x-for="p in data.people.filter((p) => !p.left || p.id == form.employee_id)" :key="p.id"><option :value="p.id" :selected="p.id == form.employee_id" x-text="p.name"></option></template></select></label>
      <label>Tên hiển thị<input x-model="form.name" required maxlength="150"></label>
      <label>Vai trò<select x-model="form.role"><template x-for="[key, label] in Object.entries(data.roles)" :key="key"><option :value="key" :selected="key === form.role" x-text="label"></option></template></select></label>
      <label x-show="form.id">Trạng thái<select x-model="form.active"><option value="1">Đang dùng</option><option value="0">Khóa</option></select></label>
      <p class="wide warn" x-show="form.left_on" x-text="`Nhân viên này đã nghỉ việc, ngày làm cuối cùng ${dmy(form.left_on)}, nên tài khoản bị khóa. Muốn mở thì chuyển lại thành Còn làm ở trang Nhân viên.`"></p>
      <p class="wide muted" x-text="form.role === 'admin' ? 'Quản trị luôn có đủ quyền.' : form.id && form.role === form.was ? 'Quyền giữ như cũ. Muốn đổi thì bấm nút Quyền ở dòng của tài khoản.' : 'Quyền sẽ đặt theo mẫu của vai trò này. Lưu xong, bấm nút Quyền ở dòng của tài khoản để chỉnh riêng.'"></p>
      <button :disabled="busy" data-icon="luu">Lưu</button>
      <button type="button" class="alt" @click="open = false" data-icon="dong">Hủy</button>
    </form>
    <div class="table"><table>
      <thead><tr><th>Tài khoản</th><th>Nhân viên</th><th>Vai trò</th><th>Trạng thái</th><th></th></tr></thead>
      <tbody>
        <template x-for="a in cut(rows, 'list')" :key="a.id">
          <tr>
            <td><strong x-text="a.username"></strong><div class="muted" x-show="a.name !== a.employee" x-text="a.name"></div></td>
            <td><span :class="{ muted: !a.employee }" x-text="a.employee ?? 'không gắn'"></span></td>
            <td><span x-text="a.role_label"></span><div class="muted" x-show="a.role !== 'admin'" x-text="a.rights_label"></div></td>
            <td><span class="tag" :class="TONES[state(a)]" x-text="status(a)"></span></td>
            <td>
              <button type="button" class="alt" :disabled="busy" @click="edit(a)" data-icon="sua">Sửa</button>
              <button type="button" class="alt" :disabled="busy" x-show="a.role !== 'admin'" @click="openRights(a)" data-icon="chon" title="Chỉnh quyền của tài khoản">Quyền</button>
              <button type="button" class="alt" :disabled="busy" x-show="a.username !== account?.username && !a.left_on && resetting !== a.id" @click="resetting = a.id" data-icon="khoa_mat_khau" title="Đặt lại mật khẩu, cấp mật khẩu tạm mới">Cấp mật khẩu</button>
              <button type="button" :disabled="busy" x-show="resetting === a.id" @click="reset(a)" data-icon="duyet" title="Xác nhận đặt lại mật khẩu">Xác nhận</button>
              <button type="button" class="alt" x-show="resetting === a.id" @click="resetting = null" data-icon="dong">Hủy</button>
            </td>
          </tr>
        </template>
        <tr x-show="!rows.length"><td colspan="5">Không có tài khoản phù hợp.</td></tr>
      </tbody>
    </table></div>
<?php phan_trang('rows', 'list') ?>
  </div>
</template>
<template x-if="data">
  <dialog class="modal" x-ref="rights" aria-labelledby="rights-title">
    <form @submit.prevent="saveRights()">
      <header><h2 id="rights-title" x-text="`Chỉnh quyền: ${rights.username}`"></h2><span class="muted" x-text="`${data.roles[rights.role] ?? ''}, ${rights.permissions.length}/${total} quyền`"></span></header>
      <div class="body">
        <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
        <p class="msg warn" x-show="needsPassword">Tài khoản này còn dùng mật khẩu chung, nhiều người biết. Lưu quyền thì hệ thống cấp luôn mật khẩu tạm riêng, mật khẩu chung không dùng được nữa.</p>
        <p class="tools">
          <button type="button" class="alt" @click="rights.permissions = [...data.templates[rights.role]]" data-icon="lui" title="Tick lại theo mẫu của vai trò">Theo vai trò</button>
          <button type="button" class="alt" @click="rights.permissions = [...data.templates.admin]" data-icon="chon">Chọn hết</button>
          <button type="button" class="alt" @click="rights.permissions = []" data-icon="bo_chon">Bỏ hết</button>
          <span class="muted">Xem công và gửi đơn của mình thì không cần tick.</span>
        </p>
        <div class="groups">
    <template x-for="[group, g] in Object.entries(data.permissions)" :key="group">
        <fieldset><legend x-text="g.label"></legend><template x-for="[action, label] in Object.entries(g.actions)" :key="action"><label><input type="checkbox" x-effect="$el.checked = rights.permissions.includes(`${group}.${action}`)" @change="tick(group, action, $el.checked)"><span x-text="label"></span></label></template></fieldset>
      </template>
        </div>
      </div>
      <footer><button type="button" class="alt" @click="$refs.rights.close()" data-icon="dong">Hủy</button><button :disabled="busy" data-icon="luu" x-text="needsPassword ? 'Lưu, cấp mật khẩu' : 'Lưu'"></button></footer>
    </form>
  </dialog>
</template>
<p class="muted" x-show="data && tab === 'list'" x-cloak>Người chấm ABC không phải vai trò riêng: ai được ghi là người chấm của một nhân viên thì xem được bảng công và duyệt cấp 1 cho người đó.</p>
