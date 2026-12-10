<?php

namespace Boca\Sms\Http\Controllers;

use Boca\Sms\Models\Patient;
use Boca\Sms\Models\Template;
use Boca\Sms\Support\Clock;
use Boca\Sms\Support\Roles;
use Boca\Sms\Support\Segments;
use Boca\Sms\Support\Text;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;

class TemplateController extends Controller
{
    public function index(Request $request)
    {
        $status = $this->status($request);
        $first = $this->listing($status, (string) $request->query('q', ''))->first();

        return $first
            ? redirect()->route('sms.templates.edit', [$first, 'status' => $status])
            : $this->page($request, null, null);
    }

    public function create(Request $request)
    {
        abort_unless(Roles::canManage($request->user()), 403, 'Only managers can create templates.');
        $t = Template::create(['name' => 'Untitled template', 'body_en' => '', 'status' => 'draft', 'group' => 'General']);

        return redirect()->route('sms.templates.edit', [$t, 'status' => 'draft']);
    }

    public function edit(Request $request, Template $template)
    {
        return $this->page($request, $template, null);
    }

    public function update(Request $request, Template $template)
    {
        if (! Roles::canManage($request->user())) {
            return back()->with('sms_error', 'Only managers can edit templates.');
        }
        $action = $request->input('action', 'save');
        $input = $request->only(['name', 'group', 'kind', 'status', 'body_en', 'body_es']);

        if ($action === 'friendly_en' || $action === 'friendly_es') {
            $field = $action === 'friendly_en' ? 'body_en' : 'body_es';
            $input[$field] = Text::smsFriendly((string) ($input[$field] ?? ''));
            session()->now('sms_info', 'Swapped á, í, ó, ú, curly quotes and emoji for plain characters. é, ñ and ¿ stay. Review, then Save.');

            return $this->page($request, $template, $input);
        }
        if ($action === 'duplicate') {
            $copy = $template->replicate(['archived_reason']);
            $copy->name = $template->name.' (copy)';
            $copy->status = 'draft';
            $copy->save();

            return redirect()->route('sms.templates.edit', [$copy, 'status' => 'draft'])->with('sms_success', 'Copied as a draft.');
        }
        if ($action === 'archive') {
            $template->update(['status' => 'archived', 'archived_reason' => 'Archived by '.Roles::displayName($request->user()).' on '.Clock::show(now(), 'M j, Y').'.']);

            return redirect()->route('sms.templates.edit', [$template, 'status' => 'archived'])->with('sms_success', 'Archived. Staff no longer see it.');
        }

        $request->validate([
            'name' => 'required|string|max:80',
            'group' => 'required|in:'.implode(',', Template::GROUPS),
            'kind' => 'required|in:rx,marketing',
            'status' => 'required|in:active,draft,archived',
            'body_en' => 'required|string|max:1600',
            'body_es' => 'nullable|string|max:1600',
        ]);
        if ($input['status'] === 'active') {
            $probe = new Template($input);
            $errors = array_values(array_map(fn ($i) => $i[1], array_filter(Text::templateIssues($probe), fn ($i) => $i[0] === 'error')));
            if ($errors) {
                return $this->page($request, $template, $input, $errors);
            }
        }
        $template->update(Arr::only($input, ['name', 'group', 'kind', 'status', 'body_en', 'body_es']) + ['archived_reason' => $input['status'] === 'archived' ? $template->archived_reason : null]);

        return redirect()->route('sms.templates.edit', [$template, 'status' => $template->status])->with('sms_success', 'Template saved.');
    }

    private function status(Request $request): string
    {
        $s = $request->query('status', 'active');

        return in_array($s, ['active', 'draft', 'archived'], true) ? $s : 'active';
    }

    private function listing(string $status, string $q)
    {
        $list = Template::where('status', $status);
        if ($q !== '') {
            $list->where(fn ($w) => $w->where('name', 'like', "%$q%")->orWhere('body_en', 'like', "%$q%")->orWhere('body_es', 'like', "%$q%"));
        }

        return $list->orderBy('group')->orderBy('name');
    }

    private function page(Request $request, ?Template $t, ?array $input, array $blockers = [])
    {
        $status = $this->status($request);
        $q = (string) $request->query('q', '');
        $groups = [];
        foreach ($this->listing($status, $q)->get() as $item) {
            $item->seg_en = Segments::count(Text::fill((string) $item->body_en))['segments'];
            $item->seg_es = $item->body_es ? Segments::count(Text::fill($item->body_es))['segments'] : 0;
            $groups[$item->group][] = $item;
        }
        $groups = array_filter(array_replace(array_fill_keys(Template::GROUPS, []), $groups));

        $probe = $t ? ($input ? new Template(array_merge($t->only(['name', 'group', 'kind', 'status', 'body_en', 'body_es']), $input)) : $t) : null;
        $samples = Patient::whereNull('opted_out_at')->orderBy('id')->limit(6)->get();
        $sample = $request->query('sample') ? Patient::find($request->query('sample')) : $samples->first();
        $preview = ($probe && $sample) ? Text::fill($probe->body($sample->language), $sample, $request->user(), ['pickup_code' => \Boca\Sms\Support\PickupCode::make($sample)]) : '';
        $counts = Template::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('sms::pages.templates', [
            'groups' => $groups, 'status' => $status, 'q' => $q, 't' => $t, 'values' => $probe,
            'issues' => $probe ? Text::templateIssues($probe) : [], 'blockers' => $blockers,
            'variables' => Text::VARIABLES, 'samples' => $samples, 'sample' => $sample, 'preview' => $preview,
            'counts' => $counts, 'manager' => Roles::canManage($request->user()),
        ]);
    }
}
