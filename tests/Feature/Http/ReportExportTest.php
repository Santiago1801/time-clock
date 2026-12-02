<?php

namespace Sd\TimeClock\Tests\Feature\Http;

use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Http\Exports\ShiftReportExport;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;

final class ReportExportTest extends TestCase
{
    use InteractsWithTimeClock;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClock(); // 2026-12-02 08:00 Costa Rica
        $this->admin = User::named('Admin');
        Gate::define('time-clock.admin', fn (User $user) => $user->is($this->admin));
        Excel::fake();
    }

    #[Test]
    public function it_downloads_the_report_as_xlsx_with_one_row_per_shift(): void
    {
        $ana = $this->employee('Ana', 'E-100');
        $luis = User::named('Luis');
        $this->punchAtLocal($ana, 'in', '2026-12-01 08:00');
        $this->punchAtLocal($ana, 'out', '2026-12-01 16:20');
        $this->punchAtLocal($ana, 'in', '2026-12-01 22:00');
        $this->punchAtLocal($ana, 'out', '2026-12-02 06:00');
        $this->punchAtLocal($luis, 'in', '2026-11-30 09:00');

        $this->actingAs($this->admin)
            ->get('/time-clock/report/export?start=2026-11-30&end=2026-12-01')
            ->assertOk();

        Excel::assertDownloaded('time-clock-report_2026-11-30_2026-12-01.xlsx', function (ShiftReportExport $export) {
            $this->assertSame(['Employee', 'Code', 'Date', 'In', 'Out', 'Hours', 'Needs review'], $export->headings());
            $this->assertSame([
                ['Ana', 'E-100', '2026-12-01', '08:00', '16:20', 8.33, 'No'],
                ['Ana', 'E-100', '2026-12-01', '22:00', '2026-12-02 06:00', 8.0, 'No'],
                ['Luis', '', '2026-11-30', '09:00', '', null, 'Yes'],
            ], $export->array());

            return true;
        });
    }

    #[Test]
    public function the_export_honours_the_user_filter(): void
    {
        $ana = $this->employee('Ana', 'E-100');
        $luis = $this->employee('Luis', 'E-200');
        foreach ([$ana, $luis] as $user) {
            $this->punchAtLocal($user, 'in', '2026-12-01 08:00');
            $this->punchAtLocal($user, 'out', '2026-12-01 09:00');
        }

        $this->actingAs($this->admin)
            ->get("/time-clock/report/export?start=2026-12-01&end=2026-12-01&user_id={$luis->id}")
            ->assertOk();

        Excel::assertDownloaded('time-clock-report_2026-12-01_2026-12-01.xlsx', function (ShiftReportExport $export) {
            return $export->array() === [['Luis', 'E-200', '2026-12-01', '08:00', '09:00', 1.0, 'No']];
        });
    }

    #[Test]
    public function headings_and_flags_are_translated(): void
    {
        $this->app->setLocale('es');
        $ana = $this->employee('Ana', 'E-100');
        $this->punchAtLocal($ana, 'in', '2026-12-01 08:00');

        $this->actingAs($this->admin)
            ->get('/time-clock/report/export?start=2026-12-01&end=2026-12-01')
            ->assertOk();

        Excel::assertDownloaded('time-clock-report_2026-12-01_2026-12-01.xlsx', function (ShiftReportExport $export) {
            $this->assertSame(['Empleado', 'Código', 'Fecha', 'Entrada', 'Salida', 'Horas', 'Requiere revisión'], $export->headings());
            $this->assertSame('Sí', $export->array()[0][6]);

            return true;
        });
    }

    #[Test]
    public function the_export_is_validated_like_the_report(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/time-clock/report/export?start=2026-12-02&end=2026-12-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end']);
    }
}
