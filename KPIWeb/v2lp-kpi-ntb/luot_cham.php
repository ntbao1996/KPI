<form class="row" @submit.prevent="load(1)">
  <label>Từ ngày<input type="date" x-model="f.from"></label>
  <label>Đến ngày<input type="date" x-model="f.to"></label>
  <label>Mã hoặc tên<input x-model="f.q"></label>
  <button data-icon="tim">Xem</button>
  <button type="button" class="alt" x-show="can('punches.export')" @click="exportCsv()" data-icon="xuat">Xuất CSV</button>
</form>
<template x-if="data">
  <div>
    <p class="muted" x-text="`${data.total.toLocaleString('vi')} lượt chấm công`"></p>
    <div class="table"><table>
      <thead><tr><th>Ngày</th><th>Giờ</th><th>Mã</th><th>Tên</th><th>Phòng ban</th><th>Máy</th><th>Mã vào/ra</th><th>Mã xác thực</th></tr></thead>
      <tbody>
        <template x-for="r in data.punches" :key="r.id">
          <tr><td x-text="dmy(r.punched_at)"></td><td x-text="hms(r.punched_at)"></td><td x-text="r.code"></td><td x-text="r.name"></td><td x-text="r.department"></td><td x-text="r.device"></td><td x-text="r.in_out_mode"></td><td x-text="r.verify_mode"></td></tr>
        </template>
        <tr x-show="!data.punches.length"><td colspan="8">Chưa có dữ liệu trong khoảng này. Vào mục Máy chấm công để tải.</td></tr>
      </tbody>
    </table></div>
<?php phan_trang_may_chu('data.total', 'data.page', 'load(N)') ?>
  </div>
</template>
