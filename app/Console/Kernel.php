<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use DB;
use App\Consignment;
use App\ConsignmentUpdate;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        Commands\BigBlueUpdateAPI::class,
        Commands\TestDelete::class,
        Commands\WOWStatusSync::class,
        Commands\OnlineExpressStatusSync::class,
        Commands\KerryindevExpressStatusSync::class,
        Commands\PushClientData::class,
        Commands\ShipmentReceivedReport::class,
        Commands\ClientApiScheduler::class,
        Commands\RemoveDuplicateRowsFromConsignmentUpdates::class,
        Commands\GenerateShcsLoginToken::class,
        Commands\SendMisToClient::class,
        Commands\NykaaDailyMisReport::class,
        Commands\NykaaBranchwisePerformanceReport::class,
        Commands\RtoTat::class,
        Commands\GSBranchwisePerformanceReport::class,
        Commands\OverallDeliveryPerformance::class,
        Commands\OverallBranchwiseProductivityReport::class,
        Commands\AuditReport::class,
        Commands\NykaaBranchwiseNddPerformanceReport::class,
        Commands\GsSddMis::class,
        Commands\ShcsMis::class,
        Commands\RemainingSms::class,
        Commands\DoPickup::class,
        Commands\NimbusPostStatusSync::class,
        Commands\DelhiveryStatusSync::class,
        Commands\DelhiveryNewStatusSync::class,
        Commands\SmartrStatusSync::class,
        Commands\EcomExpressStatusSync::class,
        Commands\JangoesStatusSync::class,
        Commands\ShipwayStatusSync::class,
        Commands\ShipwayStatusSyncNew::class,
        Commands\DemoCron::class,
        Commands\SendMisToCmpind::class,
        Commands\SendMisToHssapl::class,
        Commands\SendMisToHssrev::class,
        Commands\RemoveDuplicateRowsFromOrderUpdates::class,
        Commands\DbBackup::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('command:nimbusPostStatusSync')->hourly()->appendOutputTo(storage_path('app/Commands_logs/nimbusPostStatusSync.log'));
        $schedule->command('command:delhiveryStatusSync')->hourly()->appendOutputTo(storage_path('app/Commands_logs/delhiveryStatusSync.log'));
        $schedule->command('command:delhiveryNewStatusSync')->hourly()->appendOutputTo(storage_path('app/Commands_logs/delhiveryNewStatusSync.log'));
        $schedule->command('command:smartrStatusSync')->hourly()->appendOutputTo(storage_path('app/Commands_logs/smartrStatusSync.log'));
        $schedule->command('command:ecomExpressStatusSync')->hourlyAt(15)->appendOutputTo(storage_path('app/Commands_logs/ecomExpressStatusSync.log'));
        $schedule->command('command:jangoesStatusSync')->hourlyAt(15)->appendOutputTo(storage_path('app/Commands_logs/jangoesStatusSync.log'));
        $schedule->command('command:shipwayStatusSync')->hourlyAt(15)->appendOutputTo(storage_path('app/Commands_logs/shipwayStatusSync.log'));
        $schedule->command('command:shipwayStatusSyncNew')->hourlyAt(15)->appendOutputTo(storage_path('app/Commands_logs/shipwayStatusSyncNew.log'));
        $schedule->command('command:sendMisToCmpind')->dailyAt('21:30')->appendOutputTo(storage_path('app/Commands_logs/sendMisToCmpind.log'));
        $schedule->command('command:sendMisToHssapl')->twiceDaily(10, 22)->appendOutputTo(storage_path('app/Commands_logs/sendMisToHssapl.log'));
        $schedule->command('command:sendMisToHssrev')->dailyAt('09:18')->appendOutputTo(storage_path('app/Commands_logs/sendMisToHssrev.log'));
    }

    /**
     * Register the Closure based commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        require base_path('routes/console.php');
    }
}
