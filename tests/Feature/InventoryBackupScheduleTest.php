<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class InventoryBackupScheduleTest extends TestCase
{
    public function test_inventory_database_backup_is_scheduled_daily_at_two_in_bogota_time(): void
    {
        $events = app(Schedule::class)->events();

        $backupEvents = array_values(array_filter(
            $events,
            static fn ($event): bool => str_contains($event->command, 'inventory:backup')
        ));

        $this->assertCount(1, $backupEvents);
        $this->assertSame('0 2 * * *', $backupEvents[0]->expression);
        $this->assertSame('America/Bogota', $backupEvents[0]->timezone);
    }
}
