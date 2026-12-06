<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Contracts\\Encryption\\DecryptException;
use Illuminate\\Support\\Facades\\Crypt;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Laravel encrypted casts expand values; TEXT is required for portable storage.
        Schema::table('users', function (Blueprint $table): void {
            $table->text('phone')->nullable()->change();
        });
        Schema::table('drivers', function (Blueprint $table): void {
            $table->text('license_no')->nullable()->change();
        });

        $this->encryptLegacyColumn('users', 'phone');
        $this->encryptLegacyColumn('drivers', 'license_no');
    }

    private function encryptLegacyColumn(string $table, string $column): void
    {
        DB::table($table)
            ->whereNotNull($column)
            ->where($column, '<>', '')
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($table, $column): void {
                foreach ($rows as $row) {
                    $value = (string) $row->{$column};

                    // Safe to rerun: leave values that already decrypt with the active APP_KEY.
                    try {
                        Crypt::decryptString($value);
                        continue;
                    } catch (DecryptException) {
                        // Existing plaintext value; encrypt it below.
                    }

                    DB::table($table)->where('id', $row->id)->update([
                        $column => Crypt::encryptString($value),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Deliberately keep encrypted values; reverting would expose personal data.
    }
};
