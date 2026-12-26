<?php

namespace App\Console\Commands;

use App\NhanSu\BangDoiChieuMa;
use App\NhanSu\DocFileSql;
use App\NhanSu\NhapNhanSu;
use Illuminate\Console\Command;
use RuntimeException;

class LenhNhapNhanSu extends Command
{
    protected $signature = 'hr:import
        {sql? : File quan_ly_nhan_su.sql}
        {codes? : File CSV đối chiếu mã chấm công}
        {--dry-run : Chỉ xem trước, không lưu}';

    protected $description = 'Nhập nhân viên, lịch làm việc và mã chấm công';

    public function handle(): int
    {
        try {
            $import = new NhapNhanSu(
                new DocFileSql($this->read($this->argument('sql') ?? config('cham_cong.hr_sql'))),
                new BangDoiChieuMa($this->read($this->argument('codes') ?? config('cham_cong.hr_codes'))),
            );
            $import->run($this->option('dry-run'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        foreach ($import->counts as $label => $count) {
            $this->line("{$label}: {$count}");
        }
        foreach ($import->warnings as $warning) {
            $this->warn("- {$warning}");
        }
        $this->info($this->option('dry-run') ? 'Xem trước xong, chưa lưu gì.' : 'Đã nhập xong.');

        return self::SUCCESS;
    }

    private function read(string $path): string
    {
        return is_file($path) ? file_get_contents($path) : throw new RuntimeException("Không thấy file {$path}.");
    }
}
