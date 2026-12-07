<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extend food_requests lifecycle statuses, stock tracking, and two-party pickup scheduling columns.
     * Additive and backward-compatible with all existing NGO request records.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $this->convertEnumStatusToVarchar('food_requests', 'pending');
        } else {
            if (!Schema::hasColumn('food_requests', 'status')) {
                throw new \RuntimeException(
                    "Cannot migrate food_requests: 'status' column is missing."
                );
            }

            Schema::table('food_requests', function (Blueprint $table) {
                $table->string('status', 50)->default('pending')->change();
            });
        }

        $columnsToAdd = [
            'stock_deducted' => fn (Blueprint $table) => $table->boolean('stock_deducted')->default(false)->after('quantity'),
            'preferred_pickup_date' => fn (Blueprint $table) => $table->date('preferred_pickup_date')->nullable()->after('notes'),
            'preferred_pickup_time' => fn (Blueprint $table) => $table->time('preferred_pickup_time')->nullable()->after('preferred_pickup_date'),
            'proposed_pickup_date' => fn (Blueprint $table) => $table->date('proposed_pickup_date')->nullable()->after('preferred_pickup_time'),
            'proposed_pickup_time' => fn (Blueprint $table) => $table->time('proposed_pickup_time')->nullable()->after('proposed_pickup_date'),
            'approved_pickup_date' => fn (Blueprint $table) => $table->date('approved_pickup_date')->nullable()->after('proposed_pickup_time'),
            'approved_pickup_time' => fn (Blueprint $table) => $table->time('approved_pickup_time')->nullable()->after('approved_pickup_date'),
            'pickup_schedule_status' => fn (Blueprint $table) => $table->string('pickup_schedule_status', 30)->default('pending')->after('approved_pickup_time'),
            'schedule_proposed_at' => fn (Blueprint $table) => $table->timestamp('schedule_proposed_at')->nullable()->after('pickup_schedule_status'),
            'ready_at' => fn (Blueprint $table) => $table->timestamp('ready_at')->nullable()->after('approved_at'),
            'completed_at' => fn (Blueprint $table) => $table->timestamp('completed_at')->nullable()->after('ready_at'),
            'cancelled_at' => fn (Blueprint $table) => $table->timestamp('cancelled_at')->nullable()->after('rejected_at'),
        ];

        foreach ($columnsToAdd as $column => $defineColumn) {
            if (!Schema::hasColumn('food_requests', $column)) {
                Schema::table('food_requests', $defineColumn);
            }
        }

        // Historical approved requests already decremented food stock when approved.
        DB::table('food_requests')
            ->where('status', 'approved')
            ->update([
                'stock_deducted' => true,
                'pickup_schedule_status' => 'approved',
            ]);
    }

    /**
     * Reverse the additive columns cleanly while preserving existing records.
     * Status remains VARCHAR(50) to avoid truncating expanded lifecycle values on rollback.
     */
    public function down(): void
    {
        $existingColumns = array_values(array_filter(
            [
                'stock_deducted',
                'preferred_pickup_date',
                'preferred_pickup_time',
                'proposed_pickup_date',
                'proposed_pickup_time',
                'approved_pickup_date',
                'approved_pickup_time',
                'pickup_schedule_status',
                'schedule_proposed_at',
                'ready_at',
                'completed_at',
                'cancelled_at',
            ],
            fn (string $column) => Schema::hasColumn('food_requests', $column)
        ));

        if ($existingColumns !== []) {
            Schema::table('food_requests', function (Blueprint $table) use ($existingColumns) {
                $table->dropColumn($existingColumns);
            });
        }
    }

    private function convertEnumStatusToVarchar(string $tableName, string $defaultStatus): void
    {
        $hasStatus = Schema::hasColumn($tableName, 'status');
        $hasStatusTmp = Schema::hasColumn($tableName, 'status_tmp');

        if (!$hasStatus && !$hasStatusTmp) {
            throw new \RuntimeException(
                "Cannot migrate {$tableName}: neither 'status' nor 'status_tmp' column exists."
            );
        }

        if ($hasStatus && !$hasStatusTmp) {
            $statusColumn = $this->findColumn($tableName, 'status');
            $typeName = strtolower((string) ($statusColumn['type_name'] ?? ''));
            $fullType = strtolower((string) ($statusColumn['type'] ?? ''));

            if ($typeName === 'varchar' && str_starts_with($fullType, 'varchar(50)')) {
                return;
            }

            if ($typeName !== 'enum') {
                throw new \RuntimeException(
                    "Ambiguous '{$tableName}.status' column type '{$fullType}'; expected 'enum' or 'varchar(50)'."
                );
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->string('status_tmp', 50)->nullable()->after('quantity');
            });

            $hasStatusTmp = true;
        }

        if ($hasStatus && $hasStatusTmp) {
            $statusColumn = $this->findColumn($tableName, 'status');
            $statusTypeName = strtolower((string) ($statusColumn['type_name'] ?? ''));
            $statusFullType = strtolower((string) ($statusColumn['type'] ?? ''));

            if ($statusTypeName !== 'enum') {
                throw new \RuntimeException(
                    "Ambiguous schema on {$tableName}: non-enum 'status' ({$statusFullType}) and 'status_tmp' both exist."
                );
            }

            $tmpColumn = $this->findColumn($tableName, 'status_tmp');
            $tmpTypeName = strtolower((string) ($tmpColumn['type_name'] ?? ''));
            if ($tmpTypeName !== 'varchar') {
                throw new \RuntimeException(
                    "Ambiguous '{$tableName}.status_tmp' column type '{$tmpTypeName}'; expected 'varchar'."
                );
            }

            $hasConflictingTmpValues = DB::table($tableName)
                ->whereNotNull('status_tmp')
                ->whereRaw('CAST(`status` AS CHAR) <> `status_tmp`')
                ->exists();

            if ($hasConflictingTmpValues) {
                throw new \RuntimeException(
                    "Ambiguous '{$tableName}.status_tmp' data: existing non-null values do not match 'status'."
                );
            }

            DB::table($tableName)
                ->whereNull('status_tmp')
                ->update(['status_tmp' => DB::raw('CAST(`status` AS CHAR)')]);

            $hasUnpopulatedOrMismatched = DB::table($tableName)
                ->where(function ($query) {
                    $query->whereNull('status_tmp')
                        ->orWhereRaw('CAST(`status` AS CHAR) <> `status_tmp`');
                })
                ->exists();

            if ($hasUnpopulatedOrMismatched) {
                throw new \RuntimeException(
                    "Cannot drop '{$tableName}.status': 'status_tmp' is not safely populated for all rows."
                );
            }

            $this->ensureTmpColumnNotNullWithDefault($tableName, $defaultStatus);

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('status');
            });

            $hasStatus = false;
        }

        if (!$hasStatus && $hasStatusTmp) {
            $tmpColumn = $this->findColumn($tableName, 'status_tmp');
            $tmpTypeName = strtolower((string) ($tmpColumn['type_name'] ?? ''));
            if ($tmpTypeName !== 'varchar') {
                throw new \RuntimeException(
                    "Ambiguous '{$tableName}.status_tmp' column type '{$tmpTypeName}'; expected 'varchar'."
                );
            }

            if (DB::table($tableName)->whereNull('status_tmp')->exists()) {
                throw new \RuntimeException(
                    "Cannot rename '{$tableName}.status_tmp' to 'status': null values exist and original 'status' column is missing."
                );
            }

            $this->ensureTmpColumnNotNullWithDefault($tableName, $defaultStatus);

            Schema::table($tableName, function (Blueprint $table) {
                $table->renameColumn('status_tmp', 'status');
            });
        }
    }

    private function ensureTmpColumnNotNullWithDefault(string $tableName, string $defaultStatus): void
    {
        $tmpColumn = $this->findColumn($tableName, 'status_tmp');
        $tmpFullType = strtolower((string) ($tmpColumn['type'] ?? ''));
        $tmpNullable = (bool) ($tmpColumn['nullable'] ?? true);

        if ($tmpNullable || !str_starts_with($tmpFullType, 'varchar(50)')) {
            Schema::table($tableName, function (Blueprint $table) use ($defaultStatus) {
                $table->string('status_tmp', 50)->default($defaultStatus)->nullable(false)->change();
            });
        }
    }

    private function findColumn(string $tableName, string $columnName): ?array
    {
        foreach (Schema::getColumns($tableName) as $column) {
            if (strtolower((string) ($column['name'] ?? '')) === strtolower($columnName)) {
                return $column;
            }
        }

        return null;
    }
};
