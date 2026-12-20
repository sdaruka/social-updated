<?php

namespace Database\Factories;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class SocialAccountFactory extends Factory
{
    protected $model = SocialAccount::class;

    public function definition()
    {
        return [
            'user_id' => User::factory(),
            'provider' => 'youtube',
            'provider_account_id' => $this->faker->unique()->word,
            'token' => $this->faker->sha256,
            'refresh_token' => $this->faker->sha256,
            'token_expires_at' => now()->addHour(),
            'name' => $this->faker->name,
            'avatar' => $this->faker->imageUrl(),
            'is_active' => true,
        ];
    }
}
