<div x-show="tab === 'external'" x-cloak>
<div class="pair">
  <form class="row" x-show="external?.apis.length" @submit.prevent="load('fetch')">
    <h2>Tải từ API</h2>
    <label x-show="external?.apis.length > 1">Tải từ<select x-model="apiId"><option value="">Chọn API</option><template x-for="a in external?.apis ?? []" :key="a.id"><option :value="a.id" x-text="a.name"></option></template></select></label>
    <button :disabled="busy" data-icon="tai" title="Tải danh mục từ API">Tải về</button>
  </form>
  <form class="row" x-ref="file" @submit.prevent="load('import')">
    <h2>Nạp từ file</h2>
    <label>Excel .xlsx, JSON, CSV hoặc TXT, có cột makhoaphong và tenkhoaphong<input type="file" name="file" accept=".xlsx,.json,.csv,.txt,.tsv" required></label>
    <button :disabled="busy" data-icon="nap">Nạp file</button>
  </form>
</div>
<p class="muted">Ghép để biết khoa phòng bên kia là khoa phòng nào trên web. Nhiều khoa phòng bên kia ghép được với một khoa phòng trên web. Ghép không đổi khoa phòng của nhân viên đang có.</p>
<template x-if="external?.departments.length">
  <div class="panel">
    <div class="bar">
      <input type="search" x-model="eq" placeholder="Tìm tên hoặc mã khoa phòng" aria-label="Tìm khoa phòng ở hệ thống khác">
      <select x-model="linked" aria-label="Tình trạng ghép"><option value="">Tất cả</option><option value="no">Chưa ghép</option><option value="yes">Đã ghép</option></select>
      <span class="muted" x-text="`${external.departments.length} khoa phòng, đã ghép ${external.departments.length - addable.length}`"></span>
      <button type="button" class="alt end" x-show="addable.length" :disabled="busy" @click="pickNew()" x-text="picked.length ? 'Bỏ chọn' : 'Chọn hết'" :data-icon="picked.length ? 'bo_chon' : 'chon'" title="Chọn mọi khoa phòng web chưa có"></button>
      <button type="button" x-show="addable.length" :disabled="busy || !picked.length" @click="addPicked()" x-text="`Thêm (${picked.length})`" data-icon="them" title="Thêm khoa phòng đang chọn vào danh sách trên web"></button>
      <button type="button" :class="{ alt: addable.length, end: !addable.length }" :disabled="busy || !linksChanged" @click="saveLinks()" data-icon="luu">Lưu ghép</button>
    </div>
    <div class="table"><table>
      <thead><tr><th></th><th>Ở hệ thống khác</th><th>Trên web</th></tr></thead>
      <tbody><template x-for="d in cut(externalRows, 'external')" :key="d.id">
        <tr>
          <td><input type="checkbox" x-show="!d.department_id" :value="d.id" x-model.number="picked" :aria-label="`Chọn ${d.name}`"></td>
          <td><strong x-text="d.name"></strong><div class="muted" x-text="[d.code, d.short_code, d.is_visible ? '' : 'đang ẩn'].filter(Boolean).join(', ')"></div><div class="warn" x-show="d.gone">Không có trong lần nạp gần nhất</div></td>
          <td><select x-model="links[d.id]" :aria-label="`Khoa phòng trên web của ${d.name}`"><option value="">Chưa ghép</option><template x-for="u in data?.rows ?? []" :key="u.id"><option :value="u.id" :selected="u.id == links[d.id]" x-text="u.name"></option></template></select>
            <div class="warn" x-show="d.suggested_id && links[d.id] == d.suggested_id">Gợi ý vì trùng tên, bấm Lưu ghép để xác nhận</div></td>
        </tr>
      </template><tr x-show="!externalRows.length"><td></td><td colspan="2">Không có khoa phòng phù hợp.</td></tr></tbody>
    </table></div>
<?php phan_trang('externalRows', 'external') ?>
  </div>
</template>
</div>
