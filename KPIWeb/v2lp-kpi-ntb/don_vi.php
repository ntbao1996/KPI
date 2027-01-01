<h2>Số lượt chấm mỗi ngày</h2>
<p class="muted">Lấy theo từng người trước, rồi nhóm, rồi khoa/phòng. Không đặt ở đâu thì là 4 lượt.</p>
<template x-if="data">
  <form @submit.prevent="save()">
<?php foreach (['groups' => 'Nhóm', 'departments' => 'Khoa/phòng'] as $list => $label) { ?>
    <h3><?= $label ?></h3>
    <div class="table"><table><tbody>
      <template x-for="u in data.<?= $list ?>" :key="u.id">
        <tr><td x-text="u.name"></td><td><select x-model="u.punches_per_day" :aria-label="u.name"><option value="">Không đặt</option><option value="2">2 lượt</option><option value="4">4 lượt</option></select></td></tr>
      </template>
      <tr x-show="!data.<?= $list ?>.length"><td>Chưa có.</td></tr>
    </tbody></table></div>
<?php } ?>
    <p><button :disabled="busy">Lưu</button></p>
  </form>
</template>
<h2>Khoa phòng ở hệ thống khác</h2>
<p class="muted">Ghép để biết khoa phòng bên kia là khoa/phòng nào trên web. Nhiều khoa bên kia ghép được với một khoa trên web. Ghép không đổi khoa/phòng của nhân viên đang có.</p>
<form class="row" x-ref="file" @submit.prevent="load('import')">
  <label>File danh mục khoa phòng (Excel .xlsx, JSON, CSV hoặc TXT), có cột makhoaphong và tenkhoaphong<input type="file" name="file" accept=".xlsx,.json,.csv,.txt,.tsv" required></label>
  <button :disabled="busy">Nạp từ file</button>
  <label x-show="external?.apis.length > 1">Tải từ<select x-model="apiId"><option value="">Chọn API</option><template x-for="a in external?.apis ?? []" :key="a.id"><option :value="a.id" x-text="a.name"></option></template></select></label>
  <button type="button" x-show="external?.apis.length" :disabled="busy" @click="load('fetch')">Tải từ API</button>
</form>
<template x-if="external?.departments.length">
  <form @submit.prevent="saveLinks()">
    <p class="muted" x-text="`${external.departments.length} khoa phòng, đã ghép ${external.departments.filter((d) => d.department_id).length}. Khoa không dùng thì để trống.`"></p>
    <div class="table"><table>
      <thead><tr><th>Ở hệ thống khác</th><th>Trên web</th></tr></thead>
      <tbody><template x-for="d in external.departments" :key="d.id">
        <tr>
          <td><span x-text="d.name"></span><div class="muted" x-text="[d.code, d.short_code, d.is_visible ? '' : 'đang ẩn'].filter(Boolean).join(', ')"></div><div class="warn" x-show="d.gone">Không có trong lần nạp gần nhất</div></td>
          <td><select x-model="links[d.id]" :aria-label="`Khoa/phòng trên web của ${d.name}`"><option value="">Chưa ghép</option><template x-for="u in data?.departments ?? []" :key="u.id"><option :value="u.id" :selected="u.id == links[d.id]" x-text="u.name"></option></template></select>
            <div class="warn" x-show="d.suggested_id && links[d.id] == d.suggested_id">Gợi ý vì trùng tên, bấm Lưu ghép để xác nhận</div></td>
        </tr>
      </template></tbody>
    </table></div>
    <p><button :disabled="busy">Lưu ghép</button></p>
  </form>
</template>
