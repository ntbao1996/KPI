<template x-if="form">
  <form class="grid" @submit.prevent="save()">
    <h2>Thông tin cá nhân</h2>
    <label>Họ tên (bắt buộc)<input x-model="form.name" required maxlength="150"></label>
    <label>Tên gọi<input x-model="form.nickname" maxlength="50"></label>
    <label>Giới tính<select x-model="form.gender"><option value=""></option><option value="male">Nam</option><option value="female">Nữ</option></select></label>
    <label>Ngày sinh<input type="date" x-model="form.birthday"></label>
    <label>Điện thoại<input type="tel" x-model="form.phone" maxlength="11"></label>
    <label>Email<input type="email" x-model="form.email" maxlength="150"></label>
    <h2>Công việc</h2>
    <label>Mã nhân viên<input x-model="form.staff_code" maxlength="50"></label>
    <label>Khoa phòng<select x-model="form.department_id"><option value=""></option><template x-for="o in data.departments" :key="o.id"><option :value="o.id" :selected="o.id == form.department_id" x-text="o.name"></option></template></select></label>
    <label>Chức danh<select x-model="form.work_group_id"><option value=""></option><template x-for="o in data.groups" :key="o.id"><option :value="o.id" :selected="o.id == form.work_group_id" x-text="o.name"></option></template></select></label>
    <label>Chức danh nghề nghiệp<input x-model="form.job_title" maxlength="150"></label>
    <label>Chức vụ<input x-model="form.position" maxlength="100"></label>
    <label>Ngày vào làm<input type="date" x-model="form.hired_on"></label>
    <label>Ngày làm cuối cùng<input type="date" x-model="form.left_on"></label>
    <h2>Chấm công</h2>
    <label>Mã chấm công<input x-model="form.code" maxlength="50"></label>
    <label>Số lượt chấm mỗi ngày<select x-model="form.punches_per_day"><option value="">Theo chức danh, khoa phòng</option><option value="2">2</option><option value="4">4</option></select></label>
    <label>Người chấm ABC<select x-model="form.evaluator_id"><option value=""></option><template x-for="o in data.people" :key="o.id"><option :value="o.id" :selected="o.id == form.evaluator_id" x-text="o.name"></option></template></select></label>
    <label>Ghi chú<input x-model="form.note" maxlength="255"></label>
    <div><button :disabled="busy" x-text="id ? 'Lưu' : 'Thêm'" :data-icon="id ? 'luu' : 'them'"></button> <a href="?page=nhan_vien" data-icon="lui" title="Về danh sách nhân viên">Quay lại</a> <a href="?page=sua_nhan_vien" x-show="id" data-icon="them" title="Thêm người khác">Thêm mới</a> <button type="button" class="alt" x-show="id && can('employees.delete')" :disabled="busy" @click="remove()" data-icon="xoa" title="Xóa nhân viên thêm nhầm">Xóa</button></div>
  </form>
</template>
