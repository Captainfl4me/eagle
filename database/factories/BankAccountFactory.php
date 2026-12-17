<?php

namespace Database\Factories;

use App\Models\BankAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankAccount>
 */
class BankAccountFactory extends Factory
{
    protected $model = BankAccount::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => $this->faker->words(2, true),
            'backend' => 'cragr',
            'account_id' => (string) $this->faker->numerify('###########'),
            'credentials' => ['login' => 'jane', 'password' => 's3cret'],
            'last_synced_at' => null,
        ];
    }
}
