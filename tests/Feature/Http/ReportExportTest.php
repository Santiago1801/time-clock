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
            $this->assertSame(['Employee', 'Code', 'Date', 'In', 'Out', 'Hours', 'Needs review', 'Adjusted', 'Adjustment notes'], $export->headings());
            $this->assertSame([
                ['Ana', 'E-100', '2026-12-01', '08:00', '16:20', 8.33, 'No', 'No', ''],
                ['Ana', 'E-100', '2026-12-01', '22:00', '2026-12-02 06:00', 8.0, 'No', 'No', ''],
                ['Luis', '', '2026-11-30', '09:00', '', null, 'Yes', 'No', ''],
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
            return $export->array() === [['Luis', 'E-200', '2026-12-01', '08:00', '09:00', 1.0, 'No', 'No', '']];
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
            $this->assertSame(['Empleado', 'Código', 'Fecha', 'Entrada', 'Salida', 'Horas', 'Requiere revisión', 'Ajustado', 'Notas de ajuste'], $export->headings());
            $this->assertSame('Sí', $export->array()[0][6]);
            $this->assertSame('No', $export->array()[0][7]);

            return true;
        });
    }

    #[Test]
    public function adjusted_shifts_carry_concise_notes_with_action_reason_and_author(): void
    {
        $ana = $this->employee('Ana', 'E-100');
        $in = $this->punchAtLocal($ana, 'in', '2026-12-01 08:10');
        $this->punchAtLocal($ana, 'out', '2026-12-01 16:00');
        $this->punchAtLocal($ana, 'in', '2026-12-01 17:00');
        $this->actingAs($this->admin)->postJson('/time-clock/adjustments', [
            'user_id' => $ana->id, 'action' => 'retime', 'punch_event_id' => $in->id, 'occurred_at' => '2026-12-01T08:00', 'reason' => 'Badge reader was down',
        ])->assertCreated();
        $this->actingAs($this->admin)->postJson('/time-clock/adjustments', [
            'user_id' => $ana->id, 'action' => 'add', 'type' => 'out', 'occurred_at' => '2026-12-01T18:00', 'reason' => 'Forgot to clock out',
        ])->assertCreated();

        $this->actingAs($this->admin)
            ->get('/time-clock/report/export?start=2026-12-01&end=2026-12-01')
            ->assertOk();

        Excel::assertDownloaded('time-clock-report_2026-12-01_2026-12-01.xlsx', function (ShiftReportExport $export) {
            $this->assertSame([
                ['Ana', 'E-100', '2026-12-01', '08:00', '16:00', 8.0, 'No', 'Yes', 'Retime: Badge reader was down (Admin)'],
                ['Ana', 'E-100', '2026-12-01', '17:00', '18:00', 1.0, 'No', 'Yes', 'Add: Forgot to clock out (Admin)'],
            ], $export->array());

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
