<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\{AttendanceService, PayrollService};
use PHPUnit\Framework\TestCase;

final class PayrollCalcTest extends TestCase
{
    private const SLABS = [
        ['lower' => 0, 'upper' => 150000, 'rate' => 0],
        ['lower' => 150000, 'upper' => 233333.33, 'rate' => 6],
        ['lower' => 233333.33, 'upper' => 275000, 'rate' => 18],
        ['lower' => 275000, 'upper' => 316666.67, 'rate' => 24],
        ['lower' => 316666.67, 'upper' => 358333.33, 'rate' => 30],
        ['lower' => 358333.33, 'upper' => null, 'rate' => 36],
    ];

    public function testBelowTaxFreeThreshold(): void
    {
        $r = PayrollService::calculate(100000, 0, 0, 0, self::SLABS);
        $this->assertSame(8000.0, $r['epf_employee']);
        $this->assertSame(12000.0, $r['epf_employer']);
        $this->assertSame(3000.0, $r['etf_employer']);
        $this->assertSame(0.0, $r['apit']);
        $this->assertSame(92000.0, $r['net']);
    }

    public function testApitAcrossTwoBands(): void
    {
        // gross 250,000: 83,333.33 @6% = 5,000.00 plus 16,666.67 @18% = 3,000.00
        $r = PayrollService::calculate(200000, 50000, 0, 0, self::SLABS);
        $this->assertSame(250000.0, $r['gross']);
        $this->assertSame(8000.0, $r['apit']);
        $this->assertSame(16000.0, $r['epf_employee']); // allowances are not EPF-able
        $this->assertSame(226000.0, $r['net']);
    }

    public function testApitTopBand(): void
    {
        $this->assertSame(50000.0, PayrollService::apit(400000, self::SLABS));
    }

    public function testNoPayReducesEpfBaseAndGross(): void
    {
        $r = PayrollService::calculate(90000, 0, 0, 3, self::SLABS);
        $this->assertSame(9000.0, $r['no_pay_amount']);
        $this->assertSame(81000.0, $r['gross']);
        $this->assertSame(6480.0, $r['epf_employee']);
        $this->assertSame(9720.0, $r['epf_employer']);
        $this->assertSame(2430.0, $r['etf_employer']);
    }

    public function testNoPayIsCappedAtBasicAndNetStaysSane(): void
    {
        $r = PayrollService::calculate(30000, 0, 0, 45, self::SLABS);
        $this->assertSame(30000.0, $r['no_pay_amount']);
        $this->assertSame(0.0, $r['net']);
    }

    public function testOtherDeductionsReduceNet(): void
    {
        $this->assertSame(87000.0, PayrollService::calculate(100000, 0, 5000, 0, self::SLABS)['net']);
    }

    public function testJoinerNoPayDays(): void
    {
        $this->assertSame(15.0, PayrollService::joinerNoPayDays('2026-11-16', '2026-11'));
        $this->assertSame(0.0, PayrollService::joinerNoPayDays('2026-11-01', '2026-11'));
        $this->assertSame(0.0, PayrollService::joinerNoPayDays('2026-10-20', '2026-11'));
    }

    public function testAttendanceClassification(): void
    {
        $this->assertSame('present', AttendanceService::classify('08:55:00', '17:10:00')['status']);
        $this->assertSame('present', AttendanceService::classify('09:15:00', '17:30:00')['status']); // within grace
        $this->assertSame('late', AttendanceService::classify('09:16:00', '18:00:00')['status']);
        $this->assertSame('short', AttendanceService::classify('09:00:00', '15:00:00')['status']);
        $this->assertSame(8.5, AttendanceService::classify('09:00:00', '17:30:00')['hours']);
        $this->assertSame('absent', AttendanceService::classify(null, null)['status']);
    }
}
