<?php

namespace App\Services\TeamChat;

use App\Models\User;
use Durai\TeamChat\Contracts\ChatHost;
use Durai\TeamChat\Models\Conversation;
use Durai\TeamChat\Models\Participant;
use Illuminate\Support\Facades\DB;

/**
 * A job's group chat in the team chat package: one group per job (direct_key "job:{id}", named after the job number),
 * found or created under a row lock so Flikma web and the FlikmaChat phone app never make two. The opener and the job team
 * (owner, creator, last editor, preparer, salesperson — only colleagues who can sign in) are members.
 * Keep in step with FlikmaChat's App\Services\ChatExtras::jobThread / jobTeam (/home/user/projects/flikmaChat).
 */
class JobThread
{
    public function __construct(private User $user)
    {
    }

    public function open(int $jobId): Conversation
    {
        abort_unless(userCan('operations.jobs', 'view', $this->user), 403);
        $job = DB::table('jobs')->where('company_id', $this->user->company_id)->whereNull('deleted_at')->where('id', $jobId)
            ->first(['id', 'row_no', 'job_no', 'user_id', 'created_by', 'updated_by', 'prepared_by', 'salesperson_id']);
        abort_unless($job, 404);
        $name = mb_substr($job->row_no ?: ($job->job_no ?: '#' . $job->id), 0, 100);   // the number alone: the same in every language

        return DB::transaction(function () use ($job, $name) {
            $c = Conversation::where('company_id', $this->user->company_id)->where('direct_key', 'job:' . $job->id)->lockForUpdate()->first()
                ?? Conversation::create(['company_id' => $this->user->company_id, 'type' => 'group', 'name' => $name, 'direct_key' => 'job:' . $job->id, 'created_by' => $this->user->id]);
            foreach (array_unique([(int) $this->user->id, ...$this->team($job)]) as $uid) {
                Participant::firstOrCreate(['conversation_id' => $c->id, 'user_id' => $uid, 'company_id' => $this->user->company_id]);
            }

            return $c;
        });
    }

    /** The job's people who may chat: owner, creator, last editor, preparer (when it holds a user id) and the salesperson's user. */
    private function team(object $job): array
    {
        $ids = array_filter([$job->user_id, $job->created_by, $job->updated_by, is_numeric($job->prepared_by) ? $job->prepared_by : null]);
        if ($job->salesperson_id) {
            $ids[] = DB::table('sales_persons')->where('company_id', $this->user->company_id)->where('id', $job->salesperson_id)->value('user_id');
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        return $ids ? app(ChatHost::class)->colleagues($this->user)->whereKey($ids)->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
    }
}
