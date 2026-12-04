<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('retail_sales')) {
            Schema::create('retail_sales', function (Blueprint $table) {
                $table->id();
                $table->string('invoice_number', 50)->unique();
                $table->foreignId('cashier_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('customer_name')->nullable();
                $table->string('payment_method', 20)->default('cash');
                $table->decimal('subtotal', 15, 2)->default(0);
                $table->decimal('total_amount', 15, 2)->default(0);
                $table->decimal('paid_amount', 15, 2)->default(0);
                $table->decimal('change_amount', 15, 2)->default(0);
                $table->decimal('total_hpp', 15, 2)->default(0);
                $table->string('status', 20)->default('completed');
                $table->timestamp('sold_at');
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index('sold_at');
                $table->index('payment_method');
                $table->index('status');
                $table->index('cashier_id');
            });
        }

        if (! Schema::hasTable('retail_sale_items')) {
            Schema::create('retail_sale_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('retail_sale_id')->constrained('retail_sales')->cascadeOnDelete();
                $table->foreignId('item_id')->nullable()->constrained('items')->nullOnDelete();
                $table->foreignId('variant_id')->nullable()->constrained('item_variants')->nullOnDelete();
                $table->string('item_name_snapshot');
                $table->string('sku_snapshot', 100)->nullable();
                $table->string('size_snapshot', 50)->nullable();
                $table->integer('quantity');
                $table->decimal('selling_price', 15, 2)->default(0);
                $table->decimal('hpp', 15, 2)->default(0);
                $table->decimal('line_total', 15, 2)->default(0);
                $table->decimal('line_hpp', 15, 2)->default(0);
                $table->timestamps();

                $table->index(['retail_sale_id', 'item_id']);
                $table->index(['item_id', 'variant_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('retail_sale_items');
        Schema::dropIfExists('retail_sales');
    }
};
