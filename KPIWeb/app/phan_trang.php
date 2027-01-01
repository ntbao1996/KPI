<?php

// Thanh phân trang dưới bảng. Phần tính toán ở page() trong js/ham_chung.js. Danh sách không quá 10 dòng thì ẩn.

/** Danh sách đã tải đủ về trình duyệt. $list: biểu thức danh sách; $key: tên riêng của bảng trong trang. */
function phan_trang(string $list, string $key): void
{
    phan_trang_may_chu("{$list}.length", "pageAt('{$key}', {$list}.length)", "goPage('{$key}', N)");
}

/** Danh sách máy chủ trả từng trang. $go: lệnh mở trang, chữ N là số trang. */
function phan_trang_may_chu(string $total, string $at, string $go): void
{
    $go = fn (string $page) => str_replace('N', $page, $go); ?>
    <div class="pager" x-show="<?= $total ?> > PAGE_SIZES[0]">
      <label>Số dòng mỗi trang <select x-effect="$el.value = pageSize" @change="resize(+$el.value)"><template x-for="n in PAGE_SIZES" :key="n"><option :value="n" :selected="n === pageSize" x-text="n"></option></template></select></label>
      <span x-text="`${(<?= $at ?> - 1) * pageSize + 1}–${Math.min(<?= $at ?> * pageSize, <?= $total ?>)} trong ${<?= $total ?>} dòng`"></span>
      <span class="end">
        <button type="button" class="alt" :disabled="busy || <?= $at ?> <= 1" @click="<?= $go($at.' - 1') ?>" data-icon="truoc" title="Trang trước">Trước</button>
        <label>Trang <input type="number" min="1" :max="lastPage(<?= $total ?>)" x-effect="$el.value = <?= $at ?>" :disabled="busy" @change="<?= $go('Math.min(Math.max(Math.trunc(+$el.value) || 1, 1), lastPage('.$total.'))') ?>; $el.value = <?= $at ?>"></label>
        <span x-text="`/ ${lastPage(<?= $total ?>)}`"></span>
        <button type="button" class="alt" :disabled="busy || <?= $at ?> >= lastPage(<?= $total ?>)" @click="<?= $go($at.' + 1') ?>" data-icon="sau" title="Trang sau">Sau</button>
      </span>
    </div>
<?php
}
