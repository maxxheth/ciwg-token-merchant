<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionType;
use App\Http\Requests\StoreSubscriptionRequest;
use App\Models\Subscription;
use App\Services\SubscriptionService;
use Illuminate\Http\RedirectResponse;

class SubscriptionController extends Controller
{
    public function __construct(
        public SubscriptionService $subscriptionService,
    ) {}

    /**
     * Purchase or renew a subscription plan.
     */
    public function store(StoreSubscriptionRequest $request): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();
        $type = SubscriptionType::from($request->validated('type'));

        $this->subscriptionService->subscribe($user, $type);

        return back()->with('success', "Successfully subscribed to the {$type->label()} plan!");
    }

    /**
     * Cancel a subscription.
     */
    public function destroy(Subscription $subscription): RedirectResponse
    {
        $this->subscriptionService->cancel($subscription);

        return back()->with('success', 'Subscription cancelled.');
    }
}
