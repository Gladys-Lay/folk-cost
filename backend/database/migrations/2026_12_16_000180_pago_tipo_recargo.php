<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nuevo tipo de cobro «recargo»: el recargo por atraso se cobra después de registrar la devolución.
 * Así se distingue del saldo y se puede anular si la devolución se registró por error.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('ALTER TABLE pagos DROP CONSTRAINT IF EXISTS chk_pagos_tipo');
        DB::statement("ALTER TABLE pagos ADD CONSTRAINT chk_pagos_tipo CHECK (tipo IN ('adelanto', 'saldo', 'recargo', 'otro'))");
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement("UPDATE pagos SET tipo = 'otro' WHERE tipo = 'recargo'");
        DB::statement('ALTER TABLE pagos DROP CONSTRAINT IF EXISTS chk_pagos_tipo');
        DB::statement("ALTER TABLE pagos ADD CONSTRAINT chk_pagos_tipo CHECK (tipo IN ('adelanto', 'saldo', 'otro'))");
    }
};
