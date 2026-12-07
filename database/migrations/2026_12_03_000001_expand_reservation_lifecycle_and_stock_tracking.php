<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Expand reservation status lifecycle and add stock_deducted tracking.
     * Additive and backward-compatible with existing 'reserved', 'completed', and 'cancelled' rows.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $this->convertEnumStatusToVarchar('reservations', 'pending_approval');
        } else {
            if (!Schema::hasColumn('reservations', 'status')) {
                throw new \RuntimeException(
                    "Cannot migrate reservations: 'status' column is missing."
                );
            }

            Schema::table('reservations', function (Blueprint $table) {
                $table->string('status', 50)->default('pending_approval')->change();
            });
        }

        $columnsToAdd = [
            'stock_deducted' => fn (Blueprint $table) => $table->boolean('stock_deducted')->default(true)->after('quantity'),
            'approved_at' => fn (Blueprint $table) => $table->timestamp('approved_at')->nullable()->after('reserved_at'),
            'ready_at' => fn (Blueprint $table) => $table->timestamp('ready_at')->nullable()->after('approved_at'),
            'rejected_at' => fn (Blueprint $table) => $table->timestamp('rejected_at')->nullable()->after('cancelled_at'),
        ];

        foreach ($columnsToAdd as $column => $defineColumn) {
            if (!Schema::hasColumn('reservations', $column)) {
                Schema::table('reservations', $defineColumn);
            }
        }

        // Existing cancelled reservations already had their stock restored.
        DB::table('reservations')
            ->whereIn('status', ['cancelled', 'rejected'])
            ->update(['stock_deducted' => false]);
    }

    /**
     * Reverse the additive columns while preserving existing records.
     * Status remains VARCHAR(50) to avoid truncating expanded lifecycle values on rollback.
     */
    public function down(): void
    {
        $existingColumns = array_values(array_filter(
            ['stock_deducted', 'approved_at', 'ready_at', 'rejected_at'],
            fn (string $column) => Schema::hasColumn('reservations', $column)
        ));

        if ($existingColumns !== []) {
            Schema::table('reservations', function (Blueprint $table) use ($existingColumns) {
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
