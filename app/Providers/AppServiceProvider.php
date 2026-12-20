<?php

namespace App\Providers;

use App\Support\Observability\ObservabilityContext;
use App\Models\Comment;
use App\Models\Message;
use App\Observers\CommentEngagementObserver;
use App\Observers\MessageEngagementObserver;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\TikTok\TikTokExtendSocialite;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureObservability();

        Paginator::useBootstrapFive();

        // Optimize API Responses
        \Illuminate\Http\Resources\Json\JsonResource::withoutWrapping();

        // Prevent N+1 queries in non-production to help catch issues early
        \Illuminate\Database\Eloquent\Model::preventLazyLoading(!app()->isProduction());

        // Global Permission Gate
        // This runs before any specific Policy check
        \Illuminate\Support\Facades\Gate::before(function ($user, $ability) {
            // If the ability looks like a permission name (e.g. 'view_users'), check it
            if ($user->hasPermission($ability)) {
                return true;
            }
        });

        // Force consistent datetime serialization to prevent AM/PM switching
        \Illuminate\Support\Carbon::serializeUsing(function ($carbon) {
            return $carbon->toIso8601String();
        });

        if ($this->app->environment('production')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        Comment::observe(CommentEngagementObserver::class);
        Message::observe(MessageEngagementObserver::class);

        Event::listen(
            SocialiteWasCalled::class,
            [TikTokExtendSocialite::class, 'handle']
        );
        Event::listen(
            SocialiteWasCalled::class,
            [\SocialiteProviders\Pinterest\PinterestExtendSocialite::class, 'handle']
        );
        Event::listen(
            SocialiteWasCalled::class,
            [\SocialiteProviders\Instagram\InstagramExtendSocialite::class, 'handle']
        );
        Event::listen(
            SocialiteWasCalled::class,
            [\SocialiteProviders\LinkedIn\LinkedInExtendSocialite::class, 'handle']
        );
        Event::listen(
            SocialiteWasCalled::class,
            [\SocialiteProviders\Twitter\TwitterExtendSocialite::class, 'handle']
        );

        // Share mobile detection with all views
        \Illuminate\Support\Facades\View::composer('*', function ($view) {
            $agent = request()->header('User-Agent');
            $isMobile = preg_match('/(android|bb\d+|meego).+mobile|avantgo|bada\/|blackberry|blazer|compal|elaine|fennec|hiptop|iemobile|ip(hone|od)|iris|kindle|lge |maemo|midp|mmp|mobile.+firefox|netfront|opera m(ob|in)i|palm( os)?|phone|p(ixi|re)\/|plucker|pocket|psp|series(4|6)0|symbian|treo|up\.(browser|link)|vodafone|wap|windows ce|xda|xiino/i', $agent)
                || preg_match('/1207|6310|6590|3gso|4thp|50[1-6]i|770s|802s|a wa|abac|ac(er|oo|s\-)|ai(ko|rn)|al(av|ca|co)|amoi|an(ex|ny|yw)|aptu|ar(ch|go)|as(te|us)|attw|au(di|\-m|r |s )|avan|be(ck|ll|nq)|bi(lb|rd)|bl(ac|az)|br(e|v)w|bumb|bw\-(n|u)|c55\/|capi|ccwa|cdm\-|cell|chtm|cldc|cmd\-|co(mp|nd)|craw|da(it|ll|ng)|dbte|dc\-s|devi|dica|dmob|do(c|p)o|ds(12|\-d)|el(49|ai)|em(l2|ul)|er(ic|k0)|esl8|ez([4-7]0|os|wa|ze)|fetc|fly(\-|_)|g1 u|g560|gene|gf\-5|g\-mo|go(\.w|od)|gr(ad|un)|haie|hcit|hd\-(m|p|t)|hei\-|hi(pt|ta)|hp( i|ip)|hs\-c|ht(c(\-| |_|a|g|p|s|t)|tp)|hu(aw|tc)|i\-(20|go|ma)|i230|iac( |\-|\/)|ibro|idea|ig01|ikom|im1k|inno|ipaq|iris|ja(t|v)a|jbro|jemu|jigs|kddi|keji|kgt( |\/)|klon|kpt |kwc\-|kyo(c|k)|le(no|xi)|lg( g|\/(k|l|u)|50|54|\-[a-w])|libw|lynx|m1\-w|m3ga|m50\/|ma(te|ui|xo)|mc(01|21|ca)|m\-cr|me(rc|ri)|mi(o8|oa|ts)|mmef|mo(01|02|bi|de|do|t(\-| |o|v)|zz)|mt(50|p1|v )|mwbp|mywa|n10[0-2]|n20[2-3]|n30(0|2)|n50(0|2|5)|n7(0(0|1)|10)|ne((c|m)\-|on|tf|wf|wg|wt)|nok(6|i)|nzph|o2im|op(ti|wv)|oran|owg1|p800|pan(a|d|t)|pdxg|pg(13|\-([1-8]|c))|phil|pire|pl(ay|uc)|pn\-2|po(ck|rt|se)|prox|psio|pt\-g|qa\-a|qc(07|12|21|32|60|\-[2-7]|i\-)|qtek|r380|r600|raks|rim9|ro(ve|zo)|s55\/|sa(ge|ma|mm|ms|ny|va)|sc(01|h\-|oo|p\-)|sdk\/|se(c(\-|0|1)|47|mc|nd|ri)|sgh\-|shar|sie(\-|m)|sk\-0|sl(45|id)|sm(al|ar|b3|it|t5)|so(ft|ny)|sp(01|h\-|v\-|v )|sy(01|mb)|t2(18|50)|t6(00|10|18)|ta(gt|lk)|tcl\-|tdg\-|tel(i|m)|tim\-|t\-mo|to(pl|sh)|ts(70|m\-|m3|m5)|tx\-9|up(\.b|g1|si)|utst|v400|v750|veri|vi(rg|te)|vk(40|5[0-3]|\-v)|vm40|voda|vulc|vx(52|53|60|61|70|80|81|83|85|98)|w3c(\-| )|webc|whit|wi(g |nc|nw)|wmlb|wonu|x700|yas\-|your|zeto|zte\-/i', substr($agent, 0, 4));

            $view->with('is_mobile_device', $isMobile);
        });
    }

    private function configureObservability(): void
    {
        Queue::createPayloadUsing(function (): array {
            return [
                'trace_id' => ObservabilityContext::resolveTraceId(),
            ];
        });

        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $payload = $event->job->payload();
            $traceId = is_string($payload['trace_id'] ?? null) && $payload['trace_id'] !== ''
                ? $payload['trace_id']
                : (string) Str::uuid();

            $context = [
                'connection' => $event->connectionName,
                'queue' => $event->job->getQueue(),
                'job_id' => $event->job->getJobId(),
                'job_name' => $event->job->resolveName(),
                'attempt' => $event->job->attempts(),
            ];

            ObservabilityContext::bind($traceId, $context);
            // Log::info('Queue job processing', ObservabilityContext::context($context, $traceId));
        });

        Event::listen(JobProcessed::class, function (JobProcessed $event): void {
            $context = [
                'connection' => $event->connectionName,
                'queue' => $event->job->getQueue(),
                'job_id' => $event->job->getJobId(),
                'job_name' => $event->job->resolveName(),
                'attempt' => $event->job->attempts(),
            ];

            // Log::info('Queue job processed', ObservabilityContext::context($context));
        });

        Event::listen(JobFailed::class, function (JobFailed $event): void {
            $context = [
                'connection' => $event->connectionName,
                'queue' => $event->job->getQueue(),
                'job_id' => $event->job->getJobId(),
                'job_name' => $event->job->resolveName(),
                'attempt' => $event->job->attempts(),
                'error' => $event->exception->getMessage(),
            ];

            Log::error('Queue job failed', ObservabilityContext::context($context));
        });
    }
}
