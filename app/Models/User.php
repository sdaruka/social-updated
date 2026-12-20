<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'google_id',
        'facebook_id',
        'avatar',
        'role',
        'plan_id',
        'manager_id',
        'settings',
        'can_import_youtube',
        'watermark_enabled',
        'watermark_text',
        'email_verified_at',
        'plan_purchased_at',
        'plan_expires_at',
        'plan_payment_details',
        'ai_balance',
        'phone',
        'company',
        'address_line1',
        'address_line2',
        'city',
        'state',
        'postal_code',
        'country',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array
     */
    protected $appends = [
        'avatar_url',
        'initials',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'settings' => 'array',
            'can_import_youtube' => 'boolean',
            'watermark_enabled' => 'boolean',
            'plan_purchased_at' => 'datetime',
            'plan_expires_at' => 'datetime',
            'ai_balance' => 'decimal:4',
        ];
    }
    /**
     * Get the social accounts connected to the user.
     */
    public function socialAccounts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /**
     * Get the manager of the user.
     */
    public function manager(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function tenantId(): int
    {
        return $this->manager_id ?: $this->id;
    }

    /**
     * Get the team members managed by this user.
     */
    public function teamMembers(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(User::class, 'manager_id');
    }

    /**
     * Get the social accounts shared with this user.
     */
    public function sharedAccounts(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(SocialAccount::class, 'shared_assets', 'user_id', 'social_account_id')
            ->withPivot('manager_id')
            ->withTimestamps();
    }

    /**
     * Get all social accounts the user has access to (own + manager's shared).
     */
    public function allAccessibleSocialAccounts()
    {
        $cacheKey = "user_social_accounts:{$this->id}";

        return \Illuminate\Support\Facades\Cache::tags(["user_{$this->id}_accounts"])->remember($cacheKey, 600, function () {
            $ownAccounts = $this->socialAccounts;
            $sharedAccounts = $this->sharedAccounts;

            return $ownAccounts->merge($sharedAccounts)->unique('id');
        });
    }

    /**
     * Check if user has access to a specific social account.
     */
    public function hasAccessToAccount($socialAccountId)
    {
        if (is_object($socialAccountId)) {
            $socialAccountId = $socialAccountId->id;
        }

        // Check ownership
        if ($this->socialAccounts()->where('id', $socialAccountId)->exists()) {
            return true;
        }

        // Check shared access
        if ($this->sharedAccounts()->where('social_accounts.id', $socialAccountId)->exists()) {
            return true;
        }

        return false;
    }

    /**
     * Check if user has access to a specific post.
     */
    public function hasAccessToPost(Post $post)
    {
        // 1. Direct Ownership
        if ($post->user_id === $this->id) {
            return true;
        }

        // 2. Access to any of the post's accounts (for managers)
        $postAccountIds = $post->platform_accounts ?: [];
        foreach ($postAccountIds as $accountId) {
            if ($this->hasAccessToAccount($accountId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the media items uploaded by the user.
     */
    public function media(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Media::class);
    }

    public function posts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function repurposeJobs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\RepurposeJob::class);
    }

    public function plan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * Check if user can use a specific feature based on their plan.
     */
    public function canUseFeature(string $feature): bool
    {
        // Admins can do everything
        $role = strtolower(trim($this->role));
        if ($role === 'admin' || $role === 'super admin') {
            return true;
        }

        $limit = $this->getFeatureLimit($feature);

        // -1 means unlimited
        if ($limit === -1 || $limit === "-1") {
            return true;
        }

        $usage = $this->getFeatureUsage($feature);

        return $usage < $limit;
    }

    /**
     * Calculate current usage of a feature.
     */
    public function getFeatureUsage(string $feature): int
    {
        return match ($feature) {
            'social_accounts' => $this->socialAccounts()->count(),
            'posts_per_month' => $this->posts()->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->count(),
            'media_storage_mb' => round($this->media()->sum('size') / 1024 / 1024, 2),
            'ai_requests_per_day' => \App\Models\AIUsageLog::where('user_id', $this->id)
                ->whereDate('created_at', today())
                ->count(),
            'team_members' => $this->teamMembers()->count(),
            default => 0,
        };
    }

    /**
     * Get remaining quota for a feature.
     */
    public function getRemainingQuota(string $feature): int
    {
        $limit = $this->getFeatureLimit($feature);

        if ($limit === -1 || $limit === "-1") {
            return PHP_INT_MAX; // Unlimited
        }

        $usage = $this->getFeatureUsage($feature);
        return max(0, $limit - $usage);
    }

    /**
     * Resolve plan limit for a feature with defensive defaults.
     */
    public function getFeatureLimit(string $feature): int|string
    {
        $plan = $this->plan;
        if (!$plan) {
            return 0;
        }

        $limit = $plan->limits[$feature] ?? $plan->features[$feature] ?? null;

        if ($limit === null && $feature === 'ai_requests_per_day') {
            return self::defaultAiRequestsPerDayForPlan((string) ($plan->slug ?: $plan->name));
        }

        if (is_numeric($limit)) {
            return (int) $limit;
        }

        return $limit ?? 0;
    }

    public static function defaultAiRequestsPerDayForPlan(string $planKey): int
    {
        return match (strtolower(trim($planKey))) {
            'trial', 'free', 'free trial' => 50,
            'starter' => 500,
            'pro' => 2000,
            'business' => 5000,
            default => 100,
        };
    }
    /**
     * Check if the user has a specific permission.
     */
    public function hasPermission(string $permission): bool
    {
        // Admin role allows everything
        $role = strtolower($this->role);
        if ($role === 'admin' || $role === 'super admin') {
            return true;
        }

        // Check if the user's role has the requested permission
        // We assume User has a 'role' string that matches a Role model's name
        $userRole = \App\Models\Role::where('name', $this->role)->first();

        if (!$userRole) {
            return false;
        }

        // Check against the role's permissions
        // We use a simple query or collection check. Optimization: Cache this.
        $cacheKey = "user_permissions:{$this->id}:{$permission}";

        return \Illuminate\Support\Facades\Cache::tags(["user_{$this->id}_permissions"])->remember($cacheKey, 3600, function () use ($permission) {
            $userRole = \App\Models\Role::where('name', $this->role)->first();
            if (!$userRole)
                return false;

            return $userRole->permissions()->where('name', $permission)->exists();
        });
    }

    /**
     * Get the role record for the user.
     */
    public function roleRecord(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Role::class, 'role', 'name');
    }

    /**
     * Get the permissions for the user through their role.
     */
    public function permissions()
    {
        return $this->roleRecord ? $this->roleRecord->permissions() : collect();
    }

    /**
     * Get the knowledge base entries for the user.
     */
    public function knowledgeBases(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(KnowledgeBase::class);
    }

    /**
     * Get the user's avatar URL.
     */
    public function getAvatarUrlAttribute(): ?string
    {
        if ($this->avatar) {
            return \Illuminate\Support\Facades\Storage::url($this->avatar);
        }
        return null; // Or return a default/gravatar if preferred
    }

    /**
     * Get the user's initials.
     */
    public function getInitialsAttribute(): string
    {
        $name = $this->name ?? 'User';
        $words = explode(' ', $name);
        if (count($words) >= 2) {
            return strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
        }
        return strtoupper(substr($name, 0, 2));
    }
}
