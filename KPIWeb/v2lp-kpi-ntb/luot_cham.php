<form class="row" @submit.prevent="load(1)">
  <label>Từ ngày<input type="date" x-model="f.from"></label>
  <label>Đến ngày<input type="date" x-model="f.to"></label>
  <label>Mã hoặc tên<input x-model="f.q"></label>
  <label>Hiện<select x-model="f.show" @change="load(1)"><option value="">Tất cả lượt chấm</option><option value="fixed">Chấm bù, chỉnh giờ</option><option value="cancelled">Chấm bù đã hủy</option></select></label>
  <button :disabled="busy" data-icon="tim">Xem</button>
  <button type="button" x-show="can('punches.correct')" :disabled="busy" @click="openFix()" data-icon="them" title="Thêm lượt chấm cho người chấm thiếu">Chấm bù</button>
  <button type="button" class="alt" x-show="can('punches.sync')" :disabled="busy" @click="sync()" data-icon="tai" title="Tải lượt chấm mới từ các máy chấm công đang bật" x-text="syncing ? 'Đang tải…' : 'Tải dữ liệu'"></button>
  <button type="button" class="alt" x-show="can('punches.export')" @click="exportCsv()" data-icon="xuat">Xuất CSV</button>
</form>
<template x-if="data">
  <div>
    <p class="muted" x-text="`${data.total.toLocaleString('vi')} ${{ fixed: 'lần chấm bù, chỉnh giờ', cancelled: 'lần chấm bù đã hủy' }[data.show] ?? 'lượt chấm công'}`"></p>
    <div class="table"><table>
      <thead><tr><th>Ngày</th><th>Giờ</th><th>Mã</th><th>Tên</th><th>Phòng ban</th><th>Máy</th><th>Mã vào/ra</th><th>Mã xác thực</th><th>Chấm bù</th><th x-show="can('punches.correct')"></th></tr></thead>
      <tbody>
        <template x-for="r in data.punches" :key="`${r.id}-${r.correction_id}`">
          <tr>
            <td x-text="dmy(r.punched_at)"></td><td x-text="hms(r.punched_at)"></td><td x-text="r.code"></td><td x-text="r.name"></td><td x-text="r.department"></td><td x-text="r.device"></td><td x-text="r.in_out_mode"></td><td x-text="r.verify_mode"></td>
            <td class="wrap"><template x-if="r.correction_id"><div>
              <span class="tag warn" x-text="r.original_at ? 'Chỉnh giờ' : 'Chấm bù'"></span> <span x-show="r.original_at" x-text="`máy ghi ${hms(r.original_at)}`"></span>
              <div x-text="r.reason"></div>
              <div class="muted" x-text="`${r.created_by_name}, ${when(r.created_at)}`"></div>
              <div class="muted" x-show="r.cancelled_at" x-text="`Hủy: ${r.cancelled_by_name}, ${when(r.cancelled_at)}`"></div>
            </div></template></td>
            <td x-show="can('punches.correct')">
              <button type="button" class="alt" x-show="!r.correction_id && r.employee_id && r.employee_id !== data.self" :disabled="busy" @click="openFix(r)" data-icon="sua" :title="`Chỉnh giờ chấm của ${r.name}`">Chỉnh giờ</button>
              <button type="button" class="alt" x-show="r.correction_id && !r.cancelled_at && r.employee_id !== data.self" :disabled="busy" @click="cancelFix(r)" data-icon="xoa" title="Hủy lần chấm bù này">Hủy</button>
            </td>
          </tr>
        </template>
        <tr x-show="!data.punches.length"><td colspan="10" x-text="data.show ? 'Không có lần chấm bù nào trong khoảng này.' : 'Chưa có dữ liệu trong khoảng này.'"></td></tr>
      </tbody>
    </table></div>
<?php phan_trang_may_chu('data.total', 'data.page', 'load(N)') ?>
  </div>
</template>
<dialog class="modal small" x-ref="fix" aria-labelledby="fix-title">
  <template x-if="fix">
  <form @submit.prevent="saveFix()">
    <header><h2 id="fix-title" x-text="fix.punch ? 'Chỉnh giờ chấm' : 'Chấm bù'"></h2><span class="muted" x-text="fix.punch ? `${fix.punch.name}, ${dmy(fix.punch.punched_at)}, máy ghi ${hms(fix.punch.punched_at)}` : 'Thêm một lượt chấm cho người chấm thiếu'"></span></header>
    <div class="body">
      <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
      <template x-if="!fix.punch"><label>Ngày<input type="date" x-model="fix.date" :max="today()" required></label></template>
      <template x-if="!fix.punch"><label>Nhân viên<select x-model="fix.employee_id" required><option value="">Chọn người…</option><template x-for="p in able()" :key="p.id"><option :value="p.id" x-text="`${p.name} (mã ${p.code})`"></option></template></select></label></template>
      <label><span x-text="fix.punch ? 'Giờ đúng' : 'Giờ chấm'"></span><input type="time" x-model="fix.time" required></label>
      <label>Lý do<input x-model="fix.reason" required minlength="3" maxlength="255" placeholder="Ví dụ: quên chấm ra, máy hỏng"></label>
      <p class="muted">Bảng công tính lại ngay. Lượt máy ghi vẫn được giữ nguyên và hủy được bất cứ lúc nào trước khi chốt tháng.</p>
    </div>
    <footer><button type="button" class="alt" @click="$refs.fix.close()" data-icon="dong">Đóng</button><button :disabled="busy" data-icon="luu">Lưu</button></footer>
  </form>
  </template>
</dialog>
