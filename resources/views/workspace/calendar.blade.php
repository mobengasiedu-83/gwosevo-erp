<x-layouts.app>
<div class="page-heading"><div><p class="eyebrow">Workspace</p><h1>My Calendar</h1><p class="muted">Plan appointments, deadlines and personal reminders.</p></div></div>
<section class="card"><div class="section-heading"><div><h2>{{ $start->format('F Y') }}</h2><p class="muted">Personal calendar events for this month.</p></div><div class="inline-actions"><a class="button secondary" href="{{ route('workspace.calendar.index',['month'=>$start->copy()->subMonth()->format('Y-m')]) }}">Previous</a><a class="button secondary" href="{{ route('workspace.calendar.index',['month'=>now()->format('Y-m')]) }}">Today</a><a class="button secondary" href="{{ route('workspace.calendar.index',['month'=>$start->copy()->addMonth()->format('Y-m')]) }}">Next</a></div></div>
<div class="workspace-calendar-grid">@foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $day)<strong class="workspace-calendar-weekday">{{ $day }}</strong>@endforeach
@php($calendarStart=$start->copy()->startOfWeek()) @php($calendarEnd=$end->copy()->endOfWeek())
@while($calendarStart->lte($calendarEnd))
<div class="workspace-calendar-day {{ $calendarStart->month===$start->month?'':'is-outside' }}"><strong>{{ $calendarStart->day }}</strong>
@foreach($events->filter(fn($event)=>\Illuminate\Support\Carbon::parse($event->starts_at)->isSameDay($calendarStart)) as $event)<article class="workspace-calendar-event"><small>{{ $event->kind==='task'?'Task due':($event->kind==='approval'?'Approval due':'Personal event') }}</small>@if($event->kind==='task')<a href="{{ route('workspace.tasks.index') }}"><strong>{{ $event->title }}</strong></a>@elseif($event->kind==='approval')<a href="{{ route('workspace.approvals.index') }}"><strong>{{ $event->title }}</strong></a>@else<strong>{{ $event->title }}</strong>@endif<small>{{ $event->all_day?'All day':\Illuminate\Support\Carbon::parse($event->starts_at)->format('H:i') }}</small>@if($event->reminder_at)<small>Reminder set</small>@endif @if($event->kind==='personal')
@if($event->external_provider)<small>Synced with {{ $event->external_provider==='google'?'Google Calendar':'Outlook' }}</small>@endif
<details><summary>Edit</summary><form method="POST" action="{{ route('workspace.calendar.update',$event->id) }}" class="form-grid">@csrf @method('PUT')
<label>Title<input name="title" maxlength="180" required value="{{ $event->title }}"></label>
<label>Starts<input type="datetime-local" name="starts_at" required value="{{ \Illuminate\Support\Carbon::parse($event->starts_at)->format('Y-m-d\TH:i') }}"></label>
<label>Ends<input type="datetime-local" name="ends_at" value="{{ $event->ends_at?\Illuminate\Support\Carbon::parse($event->ends_at)->format('Y-m-d\TH:i'):'' }}"></label>
<label>Reminder time<input type="datetime-local" name="reminder_at" value="{{ $event->reminder_at?\Illuminate\Support\Carbon::parse($event->reminder_at)->format('Y-m-d\TH:i'):'' }}"></label>
<label class="workspace-checkbox"><input type="checkbox" name="all_day" value="1" @checked($event->all_day)> All day</label>
<label class="wide">Description<textarea name="description" rows="3" maxlength="4000">{{ $event->description }}</textarea></label>
<div class="wide"><button class="button button-primary">Save changes</button></div></form></details>
<form method="POST" action="{{ route('workspace.calendar.destroy',$event->id) }}" data-confirm="Remove this calendar event?">@csrf @method('DELETE')<button class="text-link">Remove</button></form>@endif</article>@endforeach</div>
@php($calendarStart->addDay())
@endwhile</div></section>
<section class="card"><h2>External calendar sync</h2><p class="muted">Personal events sync both ways. Task and approval deadlines are published from the ERP; edits to those entries in Outlook or Google are replaced on the next sync. Connections are private to you and this active organization.</p>
@if($errors->has('calendar_sync'))<div class="notice error" role="alert">{{ $errors->first('calendar_sync') }}</div>@endif
<div class="content-grid">
@foreach(['google'=>'Google Calendar','microsoft'=>'Outlook / Microsoft 365'] as $provider=>$providerName)
@php($connection=$calendarConnections->get($provider))
@php($appSettings=$calendarApps->get($provider))
<article class="card"><h3>{{ $providerName }}</h3>
@if($connection)
<p class="muted">{{ $connection->account_email ?: 'Connected account' }} · Last sync: {{ $connection->last_synced_at?->format('Y-m-d H:i') ?: 'not synced yet' }}</p>
<div class="inline-actions">
<form method="POST" action="{{ route('workspace.calendar.sync',$connection->id) }}">@csrf<button class="button button-primary">Sync now</button></form>
<form method="POST" action="{{ route('workspace.calendar.disconnect',$connection->id) }}" data-confirm="Disconnect {{ $providerName }}? Existing ERP events will be kept and no longer sync.">@csrf @method('DELETE')<button class="button secondary">Disconnect</button></form>
</div>
@elseif($appSettings && filled($appSettings->client_id) && filled($appSettings->client_secret))
<p class="muted">Connect your own account to sync your personal events and publish your task and approval deadlines.</p>
<form method="POST" action="{{ route('workspace.calendar.connect',$provider) }}">@csrf<button class="button button-primary">Connect {{ $providerName }}</button></form>
@else
<p class="muted">Not configured. Ask an administrator to configure this provider in Integration &amp; API Management.</p>
@endif
</article>
@endforeach
</div>
</section>
<section class="card"><h2>Add an event</h2><form method="POST" action="{{ route('workspace.calendar.store') }}" class="form-grid">@csrf<label>Title<input name="title" maxlength="180" required></label><label>Starts<input type="datetime-local" name="starts_at" required></label><label>Ends<input type="datetime-local" name="ends_at"></label><label>Reminder time<input type="datetime-local" name="reminder_at"><small class="muted">A notification will be created at this time.</small></label><label class="workspace-checkbox"><input type="checkbox" name="all_day" value="1"> All day</label><label class="wide">Description<textarea name="description" rows="3" maxlength="4000"></textarea></label><div class="wide"><button class="button button-primary">Save event</button></div></form></section>
</x-layouts.app>
