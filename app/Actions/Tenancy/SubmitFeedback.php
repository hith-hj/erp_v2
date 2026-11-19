<?php

declare(strict_types=1);

namespace App\Actions\Tenancy;

use App\Models\Central\Feedback;
use App\Models\Primary\User;
use App\Services\Tenancy\FeedbackService;
use Illuminate\Support\Facades\Validator;

final class SubmitFeedback
{
    public function handle(User $actor, array $data): Feedback
    {
        $current = app(FeedbackService::class)->authorize($actor, 'feedback.create');
        $input = Validator::make($data, (new \App\Http\Requests\Tenant\StoreFeedbackRequest())->rules())->validate();

        return Feedback::create([
            'tenant_id' => tenant()->id, 'reporter_id' => $current->id,
            'reporter_name' => $current->name, 'reporter_email' => $current->email,
            'kind' => $input['kind'], 'subject' => $input['subject'], 'description' => $input['description'],
            'status' => 'open',
        ]);
    }
}
