<?php

namespace App\Exports;

use App\Exports\Concerns\MencegahFormulaInjection;
use App\Models\PerangkatDaerah;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Daftar Perangkat Daerah dalam Excel. Bentuknya sekaligus contoh untuk impor: nama baru cukup ditambahkan di bawah
 * kolom "Nama Perangkat Daerah", lalu filenya diimpor lagi (PengaturanPerangkatDaerah::bacaImpor).
 */
class PerangkatDaerahExport implements FromCollection, WithHeadings, WithTitle, WithColumnWidths, WithStyles, WithCustomValueBinder
{
    use MencegahFormulaInjection;

    public const KOLOM_NAMA = 'Nama Perangkat Daerah';

    public function collection(): Collection
    {
        $pengguna = DB::table('users')->whereNotNull('perangkat_daerah_id')->selectRaw('perangkat_daerah_id, count(*) as n')->groupBy('perangkat_daerah_id')->pluck('n', 'perangkat_daerah_id');

        return PerangkatDaerah::orderBy('nama_perangkat_daerah')->get()
            ->values()
            ->map(fn (PerangkatDaerah $pd, int $i) => [$i + 1, $pd->nama_perangkat_daerah, (int) ($pengguna[$pd->id] ?? 0)]);
    }

    public function headings(): array
    {
        return ['No', self::KOLOM_NAMA, 'Jumlah Pengguna'];
    }

    public function title(): string
    {
        return 'Perangkat Daerah';
    }

    public function columnWidths(): array
    {
        return ['A' => 6, 'B' => 60, 'C' => 18];
    }

    public function styles(Worksheet $sheet): array
    {
        $akhir = $sheet->getHighestRow();

        return [
            'A1:C1' => ['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9D9D9']]],
            "A1:C{$akhir}" => ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]]],
        ];
    }
}
