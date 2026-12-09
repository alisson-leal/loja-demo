<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * NFC-e emitidas nas vendas: uma nota por venda, com número, chave de acesso,
 * protocolo e o retrato dos dados enviados. Cada loja liga a emissão nas suas vendas.
 */
return new class extends Migration
{
    private const GRANTS = [
        'Gerente' => ['fiscal.emitir'],
        'Vendedor' => ['fiscal.emitir'],
    ];

    public function up(): void
    {
        Schema::table('store_fiscal_settings', function (Blueprint $table) {
            $table->boolean('nfce_enabled')->default(false)->after('environment');
        });

        Schema::create('fiscal_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('sale_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('model')->default(65);
            $table->string('environment', 12);
            $table->string('driver', 20);
            $table->string('status', 15)->index();
            $table->unsignedSmallInteger('series');
            // O número só é reservado quando a nota vai para a Secretaria da Fazenda.
            $table->unsignedInteger('number')->nullable();
            $table->char('access_key', 44)->nullable()->unique();
            $table->string('protocol', 20)->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('authorized_at')->nullable();
            $table->unsignedBigInteger('total_cents')->default(0);
            // CPF ou CNPJ do consumidor, só quando ele pede (CPF na nota).
            $table->string('recipient_document', 14)->nullable();
            $table->string('error_code', 10)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('qr_code_url', 600)->nullable();
            $table->string('consult_url', 255)->nullable();
            $table->json('payload')->nullable();
            $table->mediumText('xml')->nullable();
            $table->string('cancel_protocol', 20)->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('void_protocol', 20)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'environment', 'series', 'number'], 'fiscal_documents_number_unique');
            $table->index(['store_id', 'created_at']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::GRANTS as $roleName => $permissions) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();

            foreach ($role ? $permissions : [] as $permission) {
                $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_documents');

        Schema::table('store_fiscal_settings', function (Blueprint $table) {
            $table->dropColumn('nfce_enabled');
        });
    }
};
