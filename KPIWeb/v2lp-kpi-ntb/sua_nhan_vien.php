<template x-if="form">
  <form class="grid" @submit.prevent="save()">
    <label>Họ tên<input x-model="form.name" required maxlength="150"></label>
    <label>Mã nhân viên<input x-model="form.staff_code" maxlength="50"></label>
    <label>Mã chấm công<input x-model="form.code" maxlength="50"></label>
    <label>Giới tính<select x-model="form.gender"><option value=""></option><option value="male">Nam</option><option value="female">Nữ</option></select></label>
    <label>Ngày sinh<input type="date" x-model="form.birthday"></label>
    <label>Điện thoại<input type="tel" x-model="form.phone" maxlength="11"></label>
    <label>Email<input type="email" x-model="form.email" maxlength="150"></label>
    <label>Chức danh<input x-model="form.job_title" maxlength="150"></label>
    <label>Tên gọi<input x-model="form.nickname" maxlength="50"></label>
    <label>Chức vụ<input x-model="form.position" maxlength="100"></label>
<?php foreach (['department_id' => ['Khoa/phòng', 'departments'], 'work_group_id' => ['Nhóm', 'groups'], 'evaluator_id' => ['Người chấm ABC', 'people']] as $field => [$label, $list]) { ?>
    <label><?= $label ?><select x-model="form.<?= $field ?>"><option value=""></option><template x-for="o in data.<?= $list ?>" :key="o.id"><option :value="o.id" :selected="o.id == form.<?= $field ?>" x-text="o.name"></option></template></select></label>
<?php } ?>
    <label>Số lượt chấm mỗi ngày<select x-model="form.punches_per_day"><option value="">Theo đơn vị</option><option value="2">2</option><option value="4">4</option></select></label>
    <label>Ngày vào làm<input type="date" x-model="form.hired_on"></label>
    <label>Ngày làm cuối cùng<input type="date" x-model="form.left_on"></label>
    <label>Ghi chú<input x-model="form.note" maxlength="255"></label>
    <div><button :disabled="busy">Lưu</button> <a href="?page=nhan_vien">Về danh sách</a> <button type="button" class="alt" :disabled="busy" @click="remove()">Xóa nhân viên thêm nhầm</button></div>
  </form>
</template>
