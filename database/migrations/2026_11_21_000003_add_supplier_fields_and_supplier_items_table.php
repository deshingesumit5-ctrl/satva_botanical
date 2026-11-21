<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('suppliers')) {
            Schema::table('suppliers', function (Blueprint $table) {
                if (!Schema::hasColumn('suppliers', 'state')) {
                    $table->string('state', 100)->nullable()->after('address');
                }
                if (!Schema::hasColumn('suppliers', 'city')) {
                    $table->string('city', 100)->nullable()->after('state');
                }
                if (!Schema::hasColumn('suppliers', 'pincode')) {
                    $table->string('pincode', 20)->nullable()->after('city');
                }
                if (!Schema::hasColumn('suppliers', 'landmark')) {
                    $table->text('landmark')->nullable()->after('pincode');
                }
                if (!Schema::hasColumn('suppliers', 'opening_balance')) {
                    $table->decimal('opening_balance', 12, 2)->default(0)->after('pan');
                }
                if (!Schema::hasColumn('suppliers', 'remarks')) {
                    $table->text('remarks')->nullable()->after('opening_balance');
                }
                if (!Schema::hasColumn('suppliers', 'bank_name')) {
                    $table->string('bank_name', 120)->nullable()->after('bank_details');
                }
                if (!Schema::hasColumn('suppliers', 'account_no')) {
                    $table->string('account_no', 30)->nullable()->after('bank_name');
                }
                if (!Schema::hasColumn('suppliers', 'ifsc_code')) {
                    $table->string('ifsc_code', 20)->nullable()->after('account_no');
                }
                if (!Schema::hasColumn('suppliers', 'micr_code')) {
                    $table->string('micr_code', 20)->nullable()->after('ifsc_code');
                }
                if (!Schema::hasColumn('suppliers', 'branch_name')) {
                    $table->string('branch_name', 120)->nullable()->after('micr_code');
                }
                if (!Schema::hasColumn('suppliers', 'branch_city')) {
                    $table->string('branch_city', 100)->nullable()->after('branch_name');
                }
                if (!Schema::hasColumn('suppliers', 'account_type')) {
                    $table->string('account_type', 50)->nullable()->after('branch_city');
                }
            });
        }

        if (!Schema::hasTable('supplier_items')) {
            Schema::create('supplier_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
                $table->enum('item_type', ['material', 'product']);
                $table->foreignId('material_id')->nullable()->constrained('materials')->cascadeOnDelete();
                $table->foreignId('product_id')->nullable()->constrained('products')->cascadeOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_items');

        if (Schema::hasTable('suppliers')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    [
                        'state',
                        'city',
                        'pincode',
                        'landmark',
                        'opening_balance',
                        'remarks',
                        'bank_name',
                        'account_no',
                        'ifsc_code',
                        'micr_code',
                        'branch_name',
                        'branch_city',
                        'account_type',
                    ],
                    fn ($col) => Schema::hasColumn('suppliers', $col)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
