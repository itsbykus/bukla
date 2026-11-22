<?php

use App\Enums\OrderStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Faz 3 review fixes:
 * - orders: refund_pending (the provider refused a refund we owe; retried) + refund_due_minor.
 * - subscription_events: a retry reuses the failed order's reference, so the same order_ref
 *   may appear once as "failed" and once as "renewed".
 * - subscriptions: provider_cancel_pending when cancelling at the provider failed (retried daily).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->unsignedInteger('refund_due_minor')->nullable());
        $this->replaceOrderStatusCheck(array_column(OrderStatus::cases(), 'value'));

        Schema::table('subscription_events', function (Blueprint $table) {
            $table->dropUnique(['order_ref']);
            $table->unique(['subscription_id', 'order_ref', 'type']);
        });

        Schema::table('subscriptions', fn (Blueprint $table) => $table->boolean('provider_cancel_pending')->default(false));
    }

    public function down(): void
    {
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn('provider_cancel_pending'));
        Schema::table('subscription_events', function (Blueprint $table) {
            $table->dropUnique(['subscription_id', 'order_ref', 'type']);
            $table->unique('order_ref');
        });
        $this->replaceOrderStatusCheck(array_values(array_diff(array_column(OrderStatus::cases(), 'value'), ['refund_pending'])));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('refund_due_minor'));
    }

    private function replaceOrderStatusCheck(array $values): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_status_values');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_values CHECK (status IN ('".implode("','", $values)."'))");
    }
};
