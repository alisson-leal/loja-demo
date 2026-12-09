<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Cadastro fiscal, base da NFC-e: dados fiscais de cada loja (empresa, endereço,
 * CSC e certificado digital), perfis fiscais (CFOP, ICMS, PIS e COFINS) e a
 * classificação de cada produto (NCM, CEST, origem e perfil).
 */
return new class extends Migration
{
    private const GRANTS = [
        'Gerente' => ['fiscal.ver'],
    ];

    public function up(): void
    {
        Schema::create('tax_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->char('cfop', 4);
            $table->string('icms_csosn', 3)->nullable();
            $table->string('icms_cst', 2)->nullable();
            // Alíquota do ICMS em centésimos de ponto percentual (1800 = 18,00%).
            $table->unsignedSmallInteger('icms_rate')->default(0);
            $table->char('pis_cst', 2);
            $table->char('cofins_cst', 2);
            // Reforma tributária (IBS/CBS): CST e classificação tributária, opcionais por enquanto.
            $table->string('ibscbs_cst', 3)->nullable();
            $table->string('ibscbs_class', 6)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->char('ncm', 8)->nullable()->after('unit')->index();
            $table->char('cest', 7)->nullable()->after('ncm');
            $table->unsignedTinyInteger('origin')->default(0)->after('cest');
            $table->foreignId('tax_profile_id')->nullable()->after('origin')->constrained()->restrictOnDelete();
        });

        Schema::create('store_fiscal_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('legal_name', 150)->nullable();
            $table->string('cnpj', 14)->nullable();
            $table->string('state_registration', 20)->nullable();
            $table->string('municipal_registration', 20)->nullable();
            $table->unsignedTinyInteger('tax_regime')->nullable();
            $table->string('zip', 8)->nullable();
            $table->string('street', 100)->nullable();
            $table->string('number', 20)->nullable();
            $table->string('complement', 60)->nullable();
            $table->string('district', 60)->nullable();
            $table->char('city_code', 7)->nullable();
            $table->string('city_name', 60)->nullable();
            $table->char('state', 2)->nullable();
            $table->string('environment', 12)->default('homologacao');
            $table->unsignedSmallInteger('nfce_series')->default(1);
            $table->unsignedInteger('nfce_next_number')->default(1);
            // Segredos guardados criptografados com a APP_KEY.
            $table->string('csc_id', 6)->nullable();
            $table->text('csc_token')->nullable();
            $table->mediumText('certificate')->nullable();
            $table->text('certificate_password')->nullable();
            $table->string('certificate_name', 190)->nullable();
            $table->string('certificate_cnpj', 14)->nullable();
            $table->timestamp('certificate_valid_until')->nullable();
            $table->timestamp('certificate_uploaded_at')->nullable();
            $table->timestamps();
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
        Schema::dropIfExists('store_fiscal_settings');

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tax_profile_id');
            $table->dropIndex(['ncm']);
            $table->dropColumn(['ncm', 'cest', 'origin']);
        });

        Schema::dropIfExists('tax_profiles');
    }
};
