<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const CATEGORIES = [
        'Loyer', 'Eau', 'Électricité', 'Internet', 'Accessoires', 'Mobilier', 'Électroménager',
        'Transport', 'Ménage', 'Maintenance', 'Réparation', 'Travaux', 'Fournitures de bureau',
        'Publicité et marketing', 'Abonnements', 'Frais administratifs', 'Autres',
    ];

    public function up(): void
    {
        // Expense categories - the defaults below, plus any the admin adds.
        Schema::create('finance_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 80)->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        DB::table('finance_expense_categories')->insert(array_map(fn ($name, $index) => [
            'name' => $name, 'slug' => Str::slug($name), 'is_active' => true, 'sort_order' => $index + 1,
            'created_at' => $now, 'updated_at' => $now,
        ], self::CATEGORIES, array_keys(self::CATEGORIES)));

        // THE expense journal: every expense (agency or property) is stored
        // exactly once here. The dashboard, collaborator balances, property
        // profitability and owner statements all read these rows - nothing
        // is copied, so an edit or cancellation updates every view at once.
        Schema::create('finance_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->nullable()->unique();
            $table->string('scope', 10); // general | property
            $table->foreignId('property_id')->nullable()->constrained('properties')->restrictOnDelete();
            // Contract type of the property when the expense was recorded.
            $table->string('contract_type', 20)->nullable();
            $table->foreignId('category_id')->constrained('finance_expense_categories')->restrictOnDelete();
            $table->foreignId('paid_by')->constrained('users')->restrictOnDelete();
            $table->date('paid_on');
            $table->string('label');
            $table->unsignedBigInteger('amount'); // cents (MAD)
            $table->string('payment_method', 20)->default('cash'); // cash | transfer | card | other
            $table->string('funding_source', 20); // advance | personal | agency
            $table->string('charged_to', 20)->default('agency'); // agency | owner | tenant
            $table->boolean('rebillable')->default(false);
            $table->string('rebill_status', 20)->default('none'); // none | pending | done
            $table->string('status', 20)->default('pending'); // pending | validated | rejected
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_name')->nullable();
            $table->string('receipt_mime', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('legacy_rental_expense_id')->nullable()->unique();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['paid_on', 'status']);
            $table->index(['paid_by', 'paid_on']);
            $table->index(['property_id', 'paid_on']);
            $table->index(['category_id', 'paid_on']);
        });

        // Money moved to / from collaborators. An advance is never an
        // expense: only what is then spent from it (finance_expenses with
        // funding_source = advance) is a charge.
        //  - advance:       user_id receives from counterparty_id (null = agency cash)
        //  - return:        user_id gives unused funds back to counterparty_id (null = agency)
        //  - reimbursement: user_id is repaid by counterparty_id (null = agency) for expenses
        //                   paid with personal funds or beyond their advance
        Schema::create('finance_advances', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->nullable()->unique();
            $table->string('type', 20);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('counterparty_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('amount'); // cents
            $table->date('occurred_on');
            $table->string('payment_method', 20)->default('cash');
            $table->string('status', 20)->default('pending');
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['user_id', 'occurred_on']);
            $table->index(['counterparty_id', 'occurred_on']);
            $table->index(['occurred_on', 'type']);
        });

        // Money between KHADMATONA and an owner: payouts of the owner's share,
        // and the owner paying back charges KHADMATONA advanced.
        Schema::create('finance_owner_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_contact_id')->index();
            $table->foreignId('property_id')->nullable()->constrained('properties')->restrictOnDelete();
            $table->string('type', 20); // payout | owner_refund
            $table->unsignedBigInteger('amount'); // cents
            $table->date('paid_on');
            $table->string('payment_method', 20)->default('transfer');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['owner_contact_id', 'paid_on']);
        });

        $this->importRentalExpenses();
    }

    /**
     * Move the Rental module's "other expenses" into the single journal so
     * they are not kept in two places. The original rows are left untouched
     * (the owner statement now reads this table instead).
     */
    private function importRentalExpenses(): void
    {
        if (! Schema::hasTable('rental_expenses')) {
            return;
        }
        $rows = DB::table('rental_expenses')->whereNull('deleted_at')->orderBy('id')->get();
        if ($rows->isEmpty()) {
            return;
        }
        $admin = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'Admin')->where('model_has_roles.model_type', 'App\\Models\\User')->value('model_id')
            ?? DB::table('users')->orderBy('id')->value('id');
        if ($admin === null) {
            return;
        }
        $categories = DB::table('finance_expense_categories')->pluck('id', 'slug');
        $map = ['utilities' => 'electricite', 'supplies' => 'accessoires', 'repairs' => 'reparation', 'taxes' => 'frais-administratifs', 'insurance' => 'frais-administratifs', 'commission' => 'autres', 'other' => 'autres'];
        $contracts = DB::table('rental_properties')->pluck('contract_type', 'id');

        foreach ($rows as $row) {
            $id = DB::table('finance_expenses')->insertGetId([
                'scope' => 'property',
                'property_id' => $row->property_id,
                'contract_type' => $contracts[$row->rental_property_id] ?? null,
                'category_id' => $categories[$map[$row->category] ?? 'autres'] ?? $categories['autres'],
                'paid_by' => $admin,
                'paid_on' => $row->incurred_on,
                'label' => $row->label,
                'amount' => $row->amount,
                'payment_method' => 'other',
                'funding_source' => 'agency',
                'charged_to' => $row->charged_to === 'owner' ? 'owner' : 'agency',
                'rebillable' => $row->charged_to === 'owner',
                'rebill_status' => $row->charged_to === 'owner' ? 'pending' : 'none',
                'status' => 'validated',
                'validated_by' => $admin,
                'validated_at' => now(),
                'notes' => $row->notes,
                'created_by' => $admin,
                'legacy_rental_expense_id' => $row->id,
                'created_at' => $row->created_at ?? now(),
                'updated_at' => now(),
            ]);
            DB::table('finance_expenses')->where('id', $id)->update(['reference' => sprintf('DEP-%s-%04d', substr((string) $row->incurred_on, 0, 4), $id)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_owner_payments');
        Schema::dropIfExists('finance_advances');
        Schema::dropIfExists('finance_expenses');
        Schema::dropIfExists('finance_expense_categories');
    }
};
