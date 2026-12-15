<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\Health\ResultStores\EloquentHealthResultStore;

return new class extends Migration
{
    public function up(): void
    {
        $connection = (new HealthCheckResultHistoryItem)->getConnectionName();
        $tableName = $this->historyTable();

        Schema::connection($connection)->create($tableName, function (Blueprint $table) {
            $table->id();

            $table->string('check_name');
            $table->string('check_label');
            $table->string('status');
            $table->text('notification_message')->nullable();
            $table->string('short_summary')->nullable();
            $table->json('meta');
            $table->timestamp('ended_at');
            $table->uuid('batch');

            $table->timestamps();
        });

        Schema::connection($connection)->table($tableName, function (Blueprint $table) {
            $table->index('created_at');
            $table->index('batch');
        });
    }

    public function down(): void
    {
        $connection = (new HealthCheckResultHistoryItem)->getConnectionName();

        Schema::connection($connection)->dropIfExists($this->historyTable());
    }

    /**
     * The table of the history model that config/health.php names.
     */
    private function historyTable(): string
    {
        $model = EloquentHealthResultStore::getHistoryItemInstance();

        if (! $model instanceof Model) {
            throw new UnexpectedValueException('The health history model must be an Eloquent model.');
        }

        return $model->getTable();
    }
};
