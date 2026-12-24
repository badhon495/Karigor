<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use App\Models\Appointment;
use App\Models\Block;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BlockController extends Controller
{
    public function show($id)
    {
        $job = Appointment::findOrFail($id);

        return view('admin.block', ['job' => $job, 'matches' => $this->matches($job)]);
    }

    public function store(Request $request, $id)
    {
        $job = Appointment::findOrFail($id);
        $data = $request->validate([
            'ids' => 'nullable|array|max:500',
            'ids.*' => 'integer',
            'block' => 'nullable|array',
            'block.*' => 'in:phone,connection',
        ]);
        $block = $data['block'] ?? [];
        $fakes = $this->matches($job)->whereIn('id', $data['ids'] ?? []);
        if (! $block && $fakes->isEmpty()) {
            return back()->with('error', 'Nothing was ticked, so nothing changed.');
        }

        DB::transaction(function () use ($job, $block, $fakes) {
            if (in_array('phone', $block)) {
                Block::updateOrCreate(['value' => $job->phone], ['type' => 'phone', 'note' => $job->name, 'expires_at' => null]);
            }
            if (in_array('connection', $block) && $job->source) {
                Block::updateOrCreate(['value' => $job->source], ['type' => 'connection', 'note' => $job->name, 'expires_at' => now()->addDays(Block::CONNECTION_DAYS)]);
            }
            // No email: a made-up booking may carry a stranger's address.
            Appointment::destroy($fakes->modelKeys());
            AdminLog::record("Fake bookings by {$job->name} ({$job->phone}): deleted {$fakes->count()}, blocked ".(implode(' and ', $block) ?: 'nothing'));
        });

        return redirect('/admin/dashboard?tab=blocked')->with('success', "Appointments deleted: {$fakes->count()}. ".($block ? 'Block saved.' : 'Nothing was blocked.'));
    }

    public function destroy($id)
    {
        $block = Block::findOrFail($id);
        $block->delete();
        AdminLog::record("Unblocked the {$block->type} of {$block->note}");

        return back()->with('success', 'Block removed. They can book online again.');
    }

    /** Upcoming appointments made with the same phone number or from the same connection. */
    private function matches(Appointment $job): Collection
    {
        return Appointment::with('mechanic')->toCome()
            ->where(fn ($q) => $q->where('phone', $job->phone)->when($job->source, fn ($q, $source) => $q->orWhere('source', $source)))
            ->chronological()->limit(500)->get();
    }
}
