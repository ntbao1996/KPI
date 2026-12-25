<template x-if="form">
  <form class="grid" @submit.prevent="save()">
    <label>Họ tên<input x-model="form.name" required maxlength="150"></label>
    <label>Mã chấm công<input x-model="form.code" maxlength="50"></label>
    <label>Tên gọi<input x-model="form.nickname" maxlength="50"></label>
    <label>Chức vụ<input x-model="form.position" maxlength="100"></label>
<?php foreach (['department_id' => ['Khoa/phòng', 'departments'], 'work_group_id' => ['Nhóm', 'groups'], 'evaluator_id' => ['Người chấm ABC', 'people']] as $field => [$label, $list]) { ?>
    <label><?= $label ?><select x-model="form.<?= $field ?>"><option value=""></option><template x-for="o in data.<?= $list ?>" :key="o.id"><option :value="o.id" :selected="o.id == form.<?= $field ?>" x-text="o.name"></option></template></select></label>
<?php } ?>
    <label>Số lượt chấm mỗi ngày<select x-model="form.punches_per_day"><option value="">Theo đơn vị</option><option value="2">2</option><option value="4">4</option></select></label>
    <label>Ngày vào làm<input type="date" x-model="form.hired_on"></label>
    <label>Ngày làm cuối cùng<input type="date" x-model="form.left_on"></label>
    <label>Ghi chú<input x-model="form.note" maxlength="255"></label>
    <div><button :disabled="busy">Lưu</button> <a href="?page=employees">Về danh sách</a></div>
  </form>
</template>
