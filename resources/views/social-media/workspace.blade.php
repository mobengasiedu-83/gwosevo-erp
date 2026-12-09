<x-layouts.app>
@php
    $platforms = ['facebook'=>'Facebook','instagram'=>'Instagram','linkedin'=>'LinkedIn','x'=>'X','tiktok'=>'TikTok','youtube'=>'YouTube','other'=>'Other'];
    $kinds = ['conversation'=>'Conversation','comment'=>'Comment','mention'=>'Mention'];
    $sectionRoutes = [
        'Social Media Dashboard'=>'social.dashboard','Connected Accounts'=>'social.accounts','Unified Social Inbox'=>'social.inbox','Posts & Publishing'=>'social.posts','Content Calendar'=>'social.calendar','Comments & Engagement'=>'social.engagement','Social Leads'=>'social.leads','Campaign Management'=>'social.campaigns','Content Library'=>'social.assets','Social Listening'=>'social.listening','Team Assignments'=>'social.assignments','Approval Workflows'=>'social.approvals','Social Analytics'=>'social.analytics','Automation Rules'=>'social.automation','Lead capture connectors'=>'social.settings',
    ];
@endphp
<div class="page-heading">
    <div><p class="eyebrow">Social Media Management / Module 03</p><h1>{{ $section }}</h1><p class="muted">Plan content, organize social work and capture activity for your organization.</p></div>
    <nav class="flex flex-wrap gap-2" aria-label="Social media sections">
        @foreach($sectionRoutes as $label=>$routeName)<a class="button {{ $section === $label ? 'button-primary' : '' }}" href="{{ route($routeName) }}">{{ $label }}</a>@endforeach
    </nav>
</div>

<div class="card mb-5 border-l-4 border-amber-400 bg-amber-50">
    <strong>Social publishing and inbox synchronization are not connected.</strong>
    <p class="muted">Account profiles are planning records, posts are not published, inbox replies are private notes, and analytics use locally captured records only. Inbound lead capture is configured in Integration &amp; API Management → Connector settings → Lead Capture.</p>
</div>

@if($section === 'Social Media Dashboard')
    <section class="stats-grid mb-5">
        @foreach(['Account profiles'=>$stats['accounts'],'Open conversations'=>$stats['inbox'],'Posts awaiting approval'=>$stats['pending'],'Posts on calendar'=>$stats['planned_posts'],'Social leads'=>$stats['leads']] as $label=>$value)<div class="card"><span class="muted">{{ $label }}</span><strong>{{ $value }}</strong></div>@endforeach
    </section>
    <div class="content-grid">
        <section class="card"><h2>Recent content plans</h2><div class="table-wrap"><table><thead><tr><th>Post</th><th>Planned for</th><th>Status</th></tr></thead><tbody>@forelse($posts as $post)<tr><td>{{ $post->title }}</td><td>{{ $post->planned_for ?: 'Not scheduled' }}</td><td>{{ str_replace('_',' ',ucfirst($post->status)) }}</td></tr>@empty<tr><td colspan="3">No content plans yet.</td></tr>@endforelse</tbody></table></div><a class="button mt-3" href="{{ route('social.posts') }}">Plan a post</a></section>
        <section class="card"><h2>Latest captured social activity</h2><div class="table-wrap"><table><thead><tr><th>Type</th><th>Platform</th><th>Item</th><th>Status</th></tr></thead><tbody>@forelse($inbox as $item)<tr><td>{{ ucfirst($item->kind) }}</td><td>{{ $platforms[$item->platform] ?? $item->platform }}</td><td>{{ \Illuminate\Support\Str::limit($item->body,70) }}</td><td>{{ str_replace('_',' ',ucfirst($item->status)) }}</td></tr>@empty<tr><td colspan="4">No social activity has been captured.</td></tr>@endforelse</tbody></table></div><a class="button mt-3" href="{{ route('social.inbox') }}">Open inbox</a></section>
    </div>
@elseif($section === 'Connected Accounts')
    <div class="content-grid"><section class="card"><h2>Save an account profile</h2><p class="muted">This only records the profile details for planning. No login or API token is collected.</p>
        @can('social.accounts.manage')<form method="post" action="{{ route('social.accounts.store') }}" class="stack-form">@csrf<label>Platform<select name="platform" required>@foreach($platforms as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label><label>Account name<input name="account_name" required maxlength="160"></label><label>Handle or page URL<input name="handle" maxlength="160"></label><label>Permission and access notes<textarea name="permission_notes" rows="3" maxlength="3000"></textarea></label><button class="button button-primary">Save unconnected profile</button></form>@else<p>Account management permission is required.</p>@endcan</section>
        <section class="card"><h2>Account profiles</h2><div class="table-wrap"><table><thead><tr><th>Platform</th><th>Account</th><th>Handle</th><th>Connection</th></tr></thead><tbody>@forelse($accounts as $account)<tr><td>{{ $platforms[$account->platform] ?? $account->platform }}</td><td>{{ $account->account_name }}</td><td>{{ $account->handle ?: '—' }}</td><td>Not connected</td></tr>@empty<tr><td colspan="4">No account profiles saved.</td></tr>@endforelse</tbody></table></div></section></div>
@elseif(in_array($section,['Unified Social Inbox','Comments & Engagement','Social Listening'],true))
    <section class="card mb-5"><h2>Capture activity manually</h2><p class="muted">Use this form to track an item you received on a platform. It does not fetch posts or send replies.</p>
    @can('social.inbox.manage')<form method="post" action="{{ route('social.inbox.items.store') }}" class="form-grid">@csrf<input type="hidden" name="kind" value="{{ $kind }}"><label>Platform<select name="platform" required>@foreach($platforms as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label><label>Author<input name="author_name" maxlength="180"></label><label>External reference (optional)<input name="external_reference" maxlength="180"></label><label>Received at<input type="datetime-local" name="received_at"></label><label class="wide">Subject<input name="subject" maxlength="255"></label><label class="wide">Message or post text<textarea name="body" required rows="3" maxlength="10000"></textarea></label><label class="wide">Tags, separated by commas<input name="tags" maxlength="1000"></label><button class="button button-primary">Save captured item</button></form>@else<p>Inbox management permission is required to add or update items.</p>@endcan</section>
    <section class="card"><h2>{{ $section }}</h2><div class="table-wrap"><table><thead><tr><th>Received</th><th>Platform / author</th><th>Item</th><th>Status / assignment</th><th>Internal response note</th></tr></thead><tbody>@forelse($items as $item)<tr><td>{{ $item->received_at ?: '—' }}</td><td>{{ $platforms[$item->platform] ?? $item->platform }}<small class="block">{{ $item->author_name ?: 'Unknown author' }}</small></td><td>{{ $item->subject ?: \Illuminate\Support\Str::limit($item->body,100) }}</td><td>@can('social.inbox.manage')<form method="post" action="{{ route('social.inbox.items.update',$item->id) }}" class="stack-form">@csrf @method('put')<select name="status">@foreach(['new','in_progress','responded','escalated','closed'] as $status)<option value="{{ $status }}" @selected($item->status===$status)>{{ str_replace('_',' ',ucfirst($status)) }}</option>@endforeach</select><select name="assigned_to_id"><option value="">Unassigned</option>@foreach($users as $user)<option value="{{ $user->id }}" @selected($item->assigned_to_id===$user->id)>{{ $user->name }}</option>@endforeach</select><button class="button">Update</button></form>@else{{ str_replace('_',' ',ucfirst($item->status)) }} · {{ $users->firstWhere('id',$item->assigned_to_id)?->name ?: 'Unassigned' }}@endcan</td><td>@can('social.inbox.manage')<form method="post" action="{{ route('social.inbox.items.reply',$item->id) }}" class="stack-form">@csrf<textarea name="response_note" rows="2" required placeholder="Internal note only">{{ $item->response_note }}</textarea><button class="button">Record note</button></form>@else{{ $item->response_note ?: '—' }}@endcan</td></tr>@empty<tr><td colspan="5">No items have been captured.</td></tr>@endforelse</tbody></table></div><div class="mt-4">{{ $items->links() }}</div></section>
@elseif(in_array($section,['Posts & Publishing','Content Calendar'],true))
    @if($section==='Posts & Publishing')<section class="card mb-5"><h2>Plan content</h2>
        @can('social.posts.manage')<form method="post" action="{{ route('social.posts.store') }}" class="form-grid">@csrf<label>Post title<input name="title" required maxlength="180"></label><label>Account profile<select name="account_id"><option value="">No account selected</option>@foreach($accounts as $account)<option value="{{ $account->id }}">{{ $platforms[$account->platform] ?? $account->platform }} · {{ $account->account_name }} (not connected)</option>@endforeach</select></label><label>Campaign<select name="campaign_id"><option value="">No campaign</option>@foreach($campaigns as $campaign)<option value="{{ $campaign->id }}">{{ $campaign->name }}</option>@endforeach</select></label><label>Owner<select name="owner_id"><option value="">Unassigned</option>@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select></label><label>Planned date and time<input type="datetime-local" name="planned_for"></label><label class="wide">Content<textarea name="body" rows="4" required maxlength="10000"></textarea></label><button class="button button-primary">Save draft</button></form>@else<p>Post management permission is required.</p>@endcan</section>@endif
    <section class="card"><h2>{{ $section==='Content Calendar'?'Planned content calendar':'Posts and publishing workflow' }}</h2><div class="table-wrap"><table><thead><tr><th>Post</th><th>Account</th><th>Planned</th><th>Status</th><th>Workflow</th></tr></thead><tbody>@forelse($posts as $post)<tr><td><strong>{{ $post->title }}</strong><small class="block">{{ \Illuminate\Support\Str::limit($post->body,130) }}</small></td><td>{{ $accounts->firstWhere('id',$post->account_id)?->account_name ?: 'Unassigned' }}</td><td>{{ $post->planned_for ?: '—' }}</td><td>{{ str_replace('_',' ',ucfirst($post->status)) }}</td><td>@if($section!=='Content Calendar')@can('social.posts.manage')@if(in_array($post->status,['draft','rejected'],true))<form method="post" action="{{ route('social.posts.submit',$post->id) }}">@csrf<button class="button">Submit for approval</button></form>@endif @endcan @can('social.posts.approve')@if($post->status==='pending_approval')<form method="post" action="{{ route('social.posts.decision',$post->id) }}" class="stack-form">@csrf<input type="hidden" name="decision" value="approved"><input name="review_comment" placeholder="Review comment"><button class="button">Approve locally</button></form><form method="post" action="{{ route('social.posts.decision',$post->id) }}" class="stack-form">@csrf<input type="hidden" name="decision" value="rejected"><input name="review_comment" placeholder="Reason (optional)"><button class="button">Reject</button></form>@endif @endcan @else—@endif</td></tr>@empty<tr><td colspan="5">No posts planned yet.</td></tr>@endforelse</tbody></table></div>@if(method_exists($posts,'links'))<div class="mt-4">{{ $posts->links() }}</div>@endif</section>
@elseif($section === 'Social Leads')
    <div class="content-grid"><section class="card"><h2>Capture a social lead</h2><p class="muted">CRM access and lead creation permission are required. Consent is optional and recorded only when the person explicitly opted in.</p>
        @if(auth()->user()->isSuperAdmin() || auth()->user()->can('leads.create'))@can('social.leads.capture')<form method="post" action="{{ route('social.leads.store') }}" class="stack-form">@csrf<div class="form-grid"><label>First name<input name="first_name" required></label><label>Last name<input name="last_name" required></label><label>Email<input type="email" name="email"></label><label>Phone<input name="phone"></label><label>Company<input name="company_name"></label><label>Platform<select name="platform">@foreach($platforms as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label><label class="wide">Source detail<input name="source_detail" placeholder="Post, referral, campaign"></label></div><label><input type="checkbox" name="email_consent" value="1"> Person explicitly opted in to email marketing</label><label><input type="checkbox" name="sms_consent" value="1"> Person explicitly opted in to SMS marketing</label><button class="button button-primary">Create CRM lead</button></form>@endcan @else<p>CRM lead access is required.</p>@endif</section>
        <section class="card"><h2>Social leads in CRM</h2><div class="table-wrap"><table><thead><tr><th>Name</th><th>Company</th><th>Email / phone</th><th>Created</th></tr></thead><tbody>@forelse($leads as $lead)<tr><td>{{ $lead->first_name }} {{ $lead->last_name }}</td><td>{{ $lead->company_name ?: '—' }}</td><td>{{ $lead->email ?: '—' }}<small class="block">{{ $lead->phone ?: '' }}</small></td><td>{{ $lead->created_at }}</td></tr>@empty<tr><td colspan="4">No social leads yet.</td></tr>@endforelse</tbody></table></div><div class="mt-4">{{ $leads->links() }}</div></section></div>
@elseif($section === 'Campaign Management')
    <section class="card"><h2>Social campaign plans</h2><p class="muted">Campaigns are shared with the marketing workspace. This view does not launch social ads or posts.</p>@can('marketing.manage')<a class="button button-primary mb-4" href="{{ route('marketing.index') }}">Open marketing workspace</a>@endcan<div class="table-wrap"><table><thead><tr><th>Campaign</th><th>Objective</th><th>Channel</th><th>Dates</th><th>Status</th><th>Tasks</th></tr></thead><tbody>@forelse($campaigns as $campaign)<tr><td>{{ $campaign->name }}</td><td>{{ \Illuminate\Support\Str::limit($campaign->objective,90) }}</td><td>{{ ucfirst($campaign->channel) }}</td><td>{{ $campaign->starts_on?->format('Y-m-d') ?: '—' }} – {{ $campaign->ends_on?->format('Y-m-d') ?: '—' }}</td><td>{{ ucfirst($campaign->status) }}</td><td>{{ $campaign->tasks_count }}</td></tr>@empty<tr><td colspan="6">No campaigns found.</td></tr>@endforelse</tbody></table></div><div class="mt-4">{{ $campaigns->links() }}</div></section>
@elseif($section === 'Content Library')
    <div class="content-grid"><section class="card"><h2>Add a content asset</h2>@can('social.assets.manage')<form method="post" enctype="multipart/form-data" action="{{ route('social.assets.store') }}" class="stack-form">@csrf<label>Asset title<input name="title" required maxlength="180"></label><label>File<input type="file" name="asset" required accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,application/pdf,text/plain"></label><label>Tags<input name="tags" maxlength="1000" placeholder="product, launch"></label><label>Usage rights and attribution<textarea name="usage_rights" required rows="3" maxlength="3000"></textarea></label><button class="button button-primary">Upload for review</button></form>@else<p>Asset management permission is required.</p>@endcan</section><section class="card"><h2>Private content library</h2><div class="table-wrap"><table><thead><tr><th>Asset</th><th>Size</th><th>Rights / attribution</th><th>Review</th><th></th></tr></thead><tbody>@forelse($assets as $asset)<tr><td>{{ $asset->title }}<small class="block">{{ $asset->original_name }}</small></td><td>{{ number_format($asset->size_bytes/1024,1) }} KB</td><td>{{ \Illuminate\Support\Str::limit($asset->usage_rights,100) }}</td><td>{{ str_replace('_',' ',ucfirst($asset->approval_status)) }}</td><td><a class="button" href="{{ route('social.assets.download',$asset->id) }}">Download</a></td></tr>@empty<tr><td colspan="5">No content assets uploaded.</td></tr>@endforelse</tbody></table></div><div class="mt-4">{{ $assets->links() }}</div></section></div>
@elseif($section === 'Team Assignments')
    <section class="card mb-5"><h2>Assign social work</h2>@can('social.assignments.manage')<form method="post" action="{{ route('social.assignments.store') }}" class="form-grid">@csrf<label>Work type<select name="record_type"><option value="inbox">Inbox item</option><option value="post">Content post</option></select></label><label>Work item<select name="record_id" required><optgroup label="Inbox">@foreach($items as $item)<option value="{{ $item->id }}">#{{ $item->id }} · {{ \Illuminate\Support\Str::limit($item->body,45) }}</option>@endforeach</optgroup><optgroup label="Posts">@foreach($posts as $post)<option value="{{ $post->id }}">#{{ $post->id }} · {{ $post->title }}</option>@endforeach</optgroup></select></label><label>Assign to<select name="assigned_to_id" required>@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select></label><button class="button button-primary">Assign</button></form>@else<p>Assignment management permission is required.</p>@endcan</section>
    <section class="card"><h2>Open inbox assignments</h2><div class="table-wrap"><table><thead><tr><th>Item</th><th>Platform</th><th>Status</th><th>Owner</th></tr></thead><tbody>@forelse($items as $item)<tr><td>{{ \Illuminate\Support\Str::limit($item->body,100) }}</td><td>{{ $platforms[$item->platform] ?? $item->platform }}</td><td>{{ str_replace('_',' ',ucfirst($item->status)) }}</td><td>{{ $users->firstWhere('id',$item->assigned_to_id)?->name ?: 'Unassigned' }}</td></tr>@empty<tr><td colspan="4">No open items.</td></tr>@endforelse</tbody></table></div><div class="mt-4">{{ $items->links() }}</div></section>
@elseif($section === 'Approval Workflows')
    <section class="card"><h2>Posts waiting for approval</h2><p class="muted">Approvals are internal workflow decisions. They do not publish content.</p><div class="table-wrap"><table><thead><tr><th>Post</th><th>Planned</th><th>Submitted</th><th>Decision</th></tr></thead><tbody>@forelse($posts as $post)<tr><td><strong>{{ $post->title }}</strong><p>{{ \Illuminate\Support\Str::limit($post->body,150) }}</p></td><td>{{ $post->planned_for ?: '—' }}</td><td>{{ $post->created_at }}</td><td>@can('social.posts.approve')<form method="post" action="{{ route('social.posts.decision',$post->id) }}" class="stack-form">@csrf<label>Decision<select name="decision"><option value="approved">Approve locally</option><option value="rejected">Reject</option></select></label><input name="review_comment" placeholder="Review notes"><button class="button button-primary">Save decision</button></form>@else Approval permission required. @endcan</td></tr>@empty<tr><td colspan="4">No posts are waiting for approval.</td></tr>@endforelse</tbody></table></div><div class="mt-4">{{ $posts->links() }}</div></section>
@elseif($section === 'Social Analytics')
    <section class="stats-grid mb-5">@foreach(['Planned posts'=>$stats['planned_posts'],'Approved posts'=>$stats['approved_posts'],'Captured social activity'=>$stats['inbox_items'],'Internal response notes'=>$stats['responses'],'Social leads'=>$stats['social_leads'],'Converted social leads'=>$stats['converted_leads']] as $label=>$value)<div class="card"><span class="muted">{{ $label }}</span><strong>{{ $value }}</strong></div>@endforeach</section><section class="card"><h2>Captured activity by platform</h2><p class="muted">These counts come from records entered into the ERP. Reach, impressions and engagement metrics are not imported.</p><div class="table-wrap"><table><thead><tr><th>Platform</th><th>Captured items</th></tr></thead><tbody>@forelse($platformActivity as $platform)<tr><td>{{ $platforms[$platform->platform] ?? ucfirst($platform->platform) }}</td><td>{{ $platform->total }}</td></tr>@empty<tr><td colspan="2">No platform activity captured yet.</td></tr>@endforelse</tbody></table></div></section>
@elseif($section === 'Automation Rules')
    <div class="content-grid"><section class="card"><h2>Local assignment rule</h2><p class="muted">Active rules only assign manually captured items. They do not reply, publish or contact platform users.</p>@can('social.rules.manage')<form method="post" action="{{ route('social.automation.store') }}" class="stack-form">@csrf<label>Rule name<input name="name" required maxlength="160"></label><label>Applies to<select name="trigger_kind">@foreach($kinds as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label><label>Text to match (optional)<input name="match_text" maxlength="180"></label><label>Assign matching item to<select name="assign_to_id"><option value="">No automatic assignment</option>@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select></label><label><input type="checkbox" name="is_active" value="1"> Enable rule</label><button class="button button-primary">Save local rule</button></form>@else<p>Automation rule permission is required.</p>@endcan</section><section class="card"><h2>Saved rules</h2><div class="table-wrap"><table><thead><tr><th>Name</th><th>Type / match</th><th>Assignment</th><th>Status</th></tr></thead><tbody>@forelse($rules as $rule)<tr><td>{{ $rule->name }}</td><td>{{ ucfirst($rule->trigger_kind) }} · {{ $rule->match_text ?: 'Any text' }}</td><td>{{ $users->firstWhere('id',$rule->assign_to_id)?->name ?: 'None' }}</td><td>{{ $rule->is_active ? 'Active' : 'Disabled' }}</td></tr>@empty<tr><td colspan="4">No rules configured.</td></tr>@endforelse</tbody></table></div></section></div>
@elseif($section === 'Social Media Settings')
    <section class="connector-section" aria-labelledby="lead-connectors-title">
        <div class="connector-section-heading">
            <div>
                <h2 id="lead-connectors-title">Lead capture connectors</h2>
                <p class="muted">Choose a platform to view its setup fields and connection details.</p>
            </div>
            <span class="connector-count">5 connectors</span>
        </div>
        <div class="connector-grid">
            <button class="connector-card" type="button" data-connector-open="facebook-connector-dialog" aria-haspopup="dialog">
                <span class="connector-card-top"><span class="connector-monogram connector-facebook" aria-hidden="true">f</span><span class="connector-state {{ $facebookAppConfigured && $facebookVerifyConfigured && $facebookPages->isNotEmpty() ? 'is-connected' : 'is-pending' }}">{{ $facebookAppConfigured && $facebookVerifyConfigured && $facebookPages->isNotEmpty() ? 'Connected' : 'Setup needed' }}</span></span>
                <span class="connector-card-title">Facebook Lead Ads</span>
                <span class="connector-card-description">Connect a Page and import submitted lead forms.</span>
                <span class="connector-card-action">Configure connector <x-ui.icon name="arrow" /></span>
            </button>
            <button class="connector-card" type="button" data-connector-open="google-ads-connector-dialog" aria-haspopup="dialog">
                <span class="connector-card-top"><span class="connector-monogram connector-google" aria-hidden="true">G</span><span class="connector-state {{ $googleAdsSettings ? 'is-connected' : 'is-pending' }}">{{ $googleAdsSettings ? 'Configured' : 'Setup needed' }}</span></span>
                <span class="connector-card-title">Google Ads</span>
                <span class="connector-card-description">Receive Google Ads lead-form submissions in CRM.</span>
                <span class="connector-card-action">Configure connector <x-ui.icon name="arrow" /></span>
            </button>
            <button class="connector-card" type="button" data-connector-open="whatsapp-connector-dialog" aria-haspopup="dialog">
                <span class="connector-card-top"><span class="connector-monogram connector-whatsapp" aria-hidden="true">W</span><span class="connector-state {{ $whatsappNumbers->isNotEmpty() ? 'is-connected' : 'is-pending' }}">{{ $whatsappNumbers->isNotEmpty() ? 'Configured' : 'Setup needed' }}</span></span>
                <span class="connector-card-title">WhatsApp Business</span>
                <span class="connector-card-description">Map business phone numbers for inbound lead capture.</span>
                <span class="connector-card-action">Configure connector <x-ui.icon name="arrow" /></span>
            </button>
            <button class="connector-card" type="button" data-connector-open="linkedin-connector-dialog" aria-haspopup="dialog">
                <span class="connector-card-top"><span class="connector-monogram connector-linkedin" aria-hidden="true">in</span><span class="connector-state {{ $linkedinSettings?->subscription_id ? 'is-connected' : 'is-pending' }}">{{ $linkedinSettings?->subscription_id ? 'Connected' : ($linkedinAppConfigured ? 'Setup needed' : 'Admin setup needed') }}</span></span>
                <span class="connector-card-title">LinkedIn Lead Gen</span>
                <span class="connector-card-description">Subscribe a sponsored account to Lead Sync notifications.</span>
                <span class="connector-card-action">Configure connector <x-ui.icon name="arrow" /></span>
            </button>
            <button class="connector-card" type="button" data-connector-open="snapchat-connector-dialog" aria-haspopup="dialog">
                <span class="connector-card-top"><span class="connector-monogram connector-snapchat" aria-hidden="true">S</span><span class="connector-state {{ $snapchatSettings?->integration_id && $snapchatSettings?->webhook_secret ? 'is-connected' : 'is-pending' }}">{{ $snapchatSettings?->integration_id && $snapchatSettings?->webhook_secret ? 'Connected' : 'Setup needed' }}</span></span>
                <span class="connector-card-title">Snapchat Lead Ads</span>
                <span class="connector-card-description">Connect one Ads account and lead generation form.</span>
                <span class="connector-card-action">Configure connector <x-ui.icon name="arrow" /></span>
            </button>
        </div>
    </section>

    <dialog class="connector-dialog" id="facebook-connector-dialog" data-connector-dialog aria-labelledby="facebook-connector-title" aria-describedby="facebook-connector-description">
        <div class="connector-dialog-panel">
            <header class="connector-dialog-header">
                <div><span class="connector-dialog-eyebrow">Lead capture connector</span><h2 id="facebook-connector-title">Facebook Lead Ads</h2><p id="facebook-connector-description">Configure Meta credentials and connect the Facebook Page for this organization.</p></div>
                <button class="icon-button connector-dialog-close" type="button" data-connector-close aria-label="Close Facebook Lead Ads settings"><x-ui.icon name="close" /></button>
            </header>
            <div class="connector-dialog-body">
                <p>Webhook callback URL: <code>{{ $facebookWebhookUrl }}</code></p>
                <p>Meta application credentials: <strong>{{ $facebookAppConfigured && $facebookVerifyConfigured ? 'Configured' : 'Not configured' }}</strong></p>
                @if($canManageFacebookApp)
                    <p class="muted">These credentials are shared across organizations. Saved values are encrypted and never displayed again.</p>
                    <form method="post" action="{{ route('social.settings.facebook-app.update') }}" class="stack-form">
                        @csrf
                        @method('put')
                        <label>Meta App ID<input type="text" name="app_id" value="{{ $facebookAppId }}" inputmode="numeric" pattern="[0-9]+" maxlength="64"></label>
                        <label>Meta App Secret<input type="password" name="app_secret" maxlength="255" autocomplete="new-password" placeholder="{{ $facebookAppConfigured ? 'Leave blank to keep saved value' : 'Enter Meta App Secret' }}" @required(!$facebookAppConfigured)></label>
                        <label>Webhook Verify Token<input type="password" name="webhook_verify_token" maxlength="255" autocomplete="new-password" placeholder="{{ $facebookVerifyConfigured ? 'Leave blank to keep saved value' : 'Enter Verify Token' }}" @required(!$facebookVerifyConfigured)></label>
                        <label>Graph API version<input name="graph_api_version" value="{{ $facebookGraphApiVersion }}" required pattern="v[0-9]+\.[0-9]+"></label>
                        <button class="button button-primary">Save Meta settings</button>
                    </form>
                    <p class="muted">Register this exact OAuth redirect URI in your Meta app: <code>{{ $facebookOAuthRedirectUri }}</code>. Facebook login requests Page listing and lead retrieval access.</p>
                    @if($facebookAppConfigured || $facebookVerifyConfigured)
                        <form method="post" action="{{ route('social.settings.facebook-app.destroy') }}" onsubmit="return confirm('Remove the shared Meta credentials? Facebook lead imports will stop until they are configured again.')" class="stack-form">
                            @csrf
                            @method('delete')
                            <button class="button">Remove shared Meta credentials</button>
                        </form>
                    @endif
                @else
                    <p class="muted">Only an Administrator can change the shared Meta app credentials. Social Media Managers can manage Page connections for their active organization below.</p>
                @endif

                <h3>Facebook Pages for this organization</h3>
                @can('social.settings.manage')
                    @if($facebookCanConnect)
                        <a class="button button-primary" href="{{ route('social.settings.facebook-pages.oauth-start') }}">Connect Facebook and fetch Pages</a>
                    @else
                        <p class="muted">Ask an Administrator to save the Meta App ID and App Secret before connecting Facebook. Manual Page setup remains available below.</p>
                    @endif
                    @if($facebookDiscoveredPages->isNotEmpty())
                        <form method="post" action="{{ route('social.settings.facebook-pages.oauth-store') }}" class="stack-form mt-4">
                            @csrf
                            <label>Facebook Page<select name="page_id" required><option value="">Choose a Facebook Page</option>@foreach($facebookDiscoveredPages as $page)<option value="{{ $page['page_id'] }}">{{ $page['page_name'] }} ({{ $page['page_id'] }})</option>@endforeach</select></label>
                            <button class="button button-primary">Connect selected Page to this organization</button>
                        </form>
                    @endif
                    <details class="mt-4">
                        <summary>Manual Page setup (advanced)</summary>
                        <form method="post" action="{{ route('social.settings.facebook-pages.store') }}" class="stack-form mt-3">
                            @csrf
                            <label>Facebook Page name<input name="page_name" required maxlength="160"></label>
                            <label>Facebook Page ID<input name="page_id" required inputmode="numeric" pattern="[0-9]+" maxlength="64"></label>
                            <label>Page access credential<input type="password" name="access_token" required maxlength="5000" autocomplete="new-password"></label>
                            <button class="button">Connect Page manually</button>
                        </form>
                    </details>
                @endcan
                <div class="table-wrap mt-4">
                    <table>
                        <thead><tr><th>Page</th><th>Page ID</th><th>Access</th><th>Actions</th></tr></thead>
                        <tbody>
                            @forelse($facebookPages as $page)
                                <tr>
                                    <td>
                                        @can('social.settings.manage')
                                            <form method="post" action="{{ route('social.settings.facebook-pages.update', $page->id) }}" class="stack-form">
                                                @csrf
                                                @method('put')
                                                <label>Page name<input name="page_name" value="{{ $page->page_name }}" required maxlength="160"></label>
                                                <label>Replace access credential (leave blank to keep current)<input type="password" name="access_token" maxlength="5000" autocomplete="new-password"></label>
                                                <button class="button">Save Page settings</button>
                                            </form>
                                        @else{{ $page->page_name }}@endcan
                                    </td>
                                    <td>{{ $page->page_id }}</td><td>Configured</td>
                                    <td>
                                        @can('social.settings.manage')
                                            <form method="post" action="{{ route('social.settings.facebook-pages.destroy', $page->id) }}" onsubmit="return confirm('Remove this Facebook Page mapping? Previously captured leads will remain in CRM.')">
                                                @csrf
                                                @method('delete')
                                                <button class="button">Remove</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty<tr><td colspan="4">No Facebook Pages are mapped to this organization.</td>@endforelse
                        </tbody>
                    </table>
                </div>
                <p class="muted">Page credentials are encrypted at rest. Imports do not automatically grant email or SMS marketing consent.</p>
            </div>
        </div>
    </dialog>

    <dialog class="connector-dialog" id="google-ads-connector-dialog" data-connector-dialog aria-labelledby="google-ads-connector-title" aria-describedby="google-ads-connector-description">
        <div class="connector-dialog-panel">
            <header class="connector-dialog-header">
                <div><span class="connector-dialog-eyebrow">Lead capture connector</span><h2 id="google-ads-connector-title">Google Ads Lead Forms</h2><p id="google-ads-connector-description">Configure an organization-specific webhook key for incoming lead forms.</p></div>
                <button class="icon-button connector-dialog-close" type="button" data-connector-close aria-label="Close Google Ads settings"><x-ui.icon name="close" /></button>
            </header>
            <div class="connector-dialog-body">
                <p class="muted">Google sends submitted lead-form data directly to this organization’s CRM webhook. This does not connect Google Ads reporting or campaign management.</p>
                @if($googleAdsSettings)<label>Webhook URL<input readonly value="{{ $googleAdsWebhookUrl }}"></label>@endif
                @can('social.settings.manage')
                    <form method="post" action="{{ route('social.settings.google-ads.update') }}" class="stack-form mt-3">
                        @csrf
                        @method('put')
                        <label>Google Ads webhook key<input type="password" name="webhook_key" maxlength="255" autocomplete="new-password" placeholder="{{ $googleAdsSettings ? 'Leave blank to keep saved key' : 'Set the same key in your Google Ads lead form' }}" @required(!$googleAdsSettings)></label>
                        <button class="button button-primary">{{ $googleAdsSettings ? 'Update Google Ads webhook' : 'Configure Google Ads Lead Forms' }}</button>
                    </form>
                    @if($googleAdsSettings)
                        <form method="post" action="{{ route('social.settings.google-ads.destroy') }}" onsubmit="return confirm('Remove this Google Ads webhook configuration?')" class="mt-3">
                            @csrf
                            @method('delete')
                            <button class="button">Remove Google Ads webhook</button>
                        </form>
                    @endif
                @else<p class="muted">Social Media Manager permission is required to configure this webhook.</p>@endcan
                <p class="muted">Register the URL and matching key in each Google Ads lead form. Google test submissions receive a successful response but are not added as CRM leads. The endpoint must be publicly reachable over HTTPS.</p>
            </div>
        </div>
    </dialog>

    <dialog class="connector-dialog" id="whatsapp-connector-dialog" data-connector-dialog aria-labelledby="whatsapp-connector-title" aria-describedby="whatsapp-connector-description">
        <div class="connector-dialog-panel">
            <header class="connector-dialog-header">
                <div><span class="connector-dialog-eyebrow">Lead capture connector</span><h2 id="whatsapp-connector-title">WhatsApp Business</h2><p id="whatsapp-connector-description">Map Cloud API phone numbers to this organization for inbound lead capture.</p></div>
                <button class="icon-button connector-dialog-close" type="button" data-connector-close aria-label="Close WhatsApp Business settings"><x-ui.icon name="close" /></button>
            </header>
            <div class="connector-dialog-body">
                <p class="muted">The first inbound customer message creates one CRM lead per contact and business number. Message contents and outbound status events are not stored as leads.</p>
                <label>Meta webhook callback URL<input readonly value="{{ $whatsappWebhookUrl }}"></label>
                @can('social.settings.manage')
                    <form method="post" action="{{ route('social.settings.whatsapp-business.numbers.store') }}" class="form-grid mt-3">
                        @csrf
                        <label>WhatsApp Business Account ID (optional)<input name="business_account_id" inputmode="numeric" pattern="[0-9]+" maxlength="64"></label>
                        <label>Phone Number ID<input name="phone_number_id" required inputmode="numeric" pattern="[0-9]+" maxlength="64"></label>
                        <label>Display phone number (optional)<input name="display_phone_number" maxlength="32" placeholder="+15551234567"></label>
                        <button class="button button-primary">Map WhatsApp number to this organization</button>
                    </form>
                @endcan
                <div class="table-wrap mt-4">
                    <table>
                        <thead><tr><th>Display number</th><th>Phone Number ID</th><th>Business Account ID</th><th>Actions</th></tr></thead>
                        <tbody>
                            @forelse($whatsappNumbers as $number)
                                <tr><td>{{ $number->display_phone_number ?: '—' }}</td><td>{{ $number->phone_number_id }}</td><td>{{ $number->business_account_id ?: '—' }}</td><td>
                                    @can('social.settings.manage')
                                        <form method="post" action="{{ route('social.settings.whatsapp-business.numbers.destroy', $number->id) }}" onsubmit="return confirm('Remove this WhatsApp number mapping? Existing CRM leads will remain.')">
                                            @csrf
                                            @method('delete')
                                            <button class="button">Remove</button>
                                        </form>
                                    @endcan
                                </td></tr>
                            @empty<tr><td colspan="4">No WhatsApp Business numbers are mapped to this organization.</td>@endforelse
                        </tbody>
                    </table>
                </div>
                <p class="muted">Subscribe the Meta app to the WhatsApp Business Account’s <code>messages</code> webhook field. The app secret and verify token configured above are shared with the Facebook webhook.</p>
            </div>
        </div>
    </dialog>

    <dialog class="connector-dialog" id="linkedin-connector-dialog" data-connector-dialog aria-labelledby="linkedin-connector-title" aria-describedby="linkedin-connector-description">
        <div class="connector-dialog-panel">
            <header class="connector-dialog-header">
                <div><span class="connector-dialog-eyebrow">Lead capture connector</span><h2 id="linkedin-connector-title">LinkedIn Lead Gen Forms</h2><p id="linkedin-connector-description">Configure the approved Lead Sync app and sponsored account for this organization.</p></div>
                <button class="icon-button connector-dialog-close" type="button" data-connector-close aria-label="Close LinkedIn settings"><x-ui.icon name="close" /></button>
            </header>
            <div class="connector-dialog-body">
                <p class="muted">Lead Sync requires LinkedIn approval and an access token with <code>r_marketing_leadgen_automation</code>. This connection subscribes to sponsored leads for one advertising account.</p>
                <p>LinkedIn app signing secret: <strong>{{ $linkedinAppConfigured ? 'Configured' : 'Not configured' }}</strong></p>
                @if($canManageLinkedInApp)
                    <form method="post" action="{{ route('social.settings.linkedin-app.update') }}" class="stack-form">
                        @csrf
                        @method('put')
                        <label>LinkedIn app client secret<input type="password" name="app_secret" maxlength="255" autocomplete="new-password" placeholder="{{ $linkedinAppConfigured ? 'Leave blank to keep saved value' : 'Enter approved LinkedIn app client secret' }}" @required(!$linkedinAppConfigured)></label>
                        <button class="button">Save LinkedIn app signing secret</button>
                    </form>
                    <p class="muted">This shared secret validates LinkedIn webhook challenges and signatures. It is encrypted and never displayed again.</p>
                @endif
                @if($linkedinWebhookUrl)
                    <label>LinkedIn notification callback URL<input readonly value="{{ $linkedinWebhookUrl }}"></label>
                    <p class="muted">Subscription status: {{ $linkedinSettings->subscription_id ? 'Active' : 'Not active' }} for {{ $linkedinSettings->owner_urn }}.</p>
                @endif
                @can('social.settings.manage')
                    @if($linkedinAppConfigured)
                        <form method="post" action="{{ route('social.settings.linkedin-leads.update') }}" class="stack-form mt-3">
                            @csrf
                            @method('put')
                            <label>LinkedIn Lead Sync access token<input type="password" name="access_token" maxlength="5000" autocomplete="new-password" placeholder="{{ $linkedinSettings ? 'Leave blank to keep saved token' : 'Paste an approved Lead Sync access token' }}" @required(!$linkedinSettings)></label>
                            <label>Sponsored advertising account URN<input name="owner_urn" value="{{ $linkedinSettings?->owner_urn }}" required maxlength="120" pattern="urn:li:sponsoredAccount:[0-9]+" placeholder="urn:li:sponsoredAccount:123456"></label>
                            <button class="button button-primary">{{ $linkedinSettings?->subscription_id ? 'Update LinkedIn Lead Sync' : 'Connect LinkedIn Lead Sync' }}</button>
                        </form>
                        @if($linkedinSettings)
                            <form method="post" action="{{ route('social.settings.linkedin-leads.destroy') }}" onsubmit="return confirm('Remove this LinkedIn Lead Sync subscription?')" class="mt-3">
                                @csrf
                                @method('delete')
                                <button class="button">Disconnect LinkedIn</button>
                            </form>
                        @endif
                    @else<p class="muted">Ask an Administrator to save the approved LinkedIn app client secret before connecting an account.</p>@endif
                @endcan
                <p class="muted">The callback must use a publicly reachable HTTPS URL. Test leads are ignored; real leads are deduplicated by LinkedIn response URN and event time. Access tokens and app secrets are encrypted at rest.</p>
            </div>
        </div>
    </dialog>

    <dialog class="connector-dialog" id="snapchat-connector-dialog" data-connector-dialog aria-labelledby="snapchat-connector-title" aria-describedby="snapchat-connector-description">
        <div class="connector-dialog-panel">
            <header class="connector-dialog-header">
                <div><span class="connector-dialog-eyebrow">Lead capture connector</span><h2 id="snapchat-connector-title">Snapchat Lead Ads</h2><p id="snapchat-connector-description">Connect one Snapchat Ads account and lead form for this organization.</p></div>
                <button class="icon-button connector-dialog-close" type="button" data-connector-close aria-label="Close Snapchat settings"><x-ui.icon name="close" /></button>
            </header>
            <div class="connector-dialog-body">
                <p class="muted">Snapchat creates the webhook integration and returns the HMAC signing secret, which is stored encrypted.</p>
                @if($snapchatWebhookUrl)
                    <label>Snapchat webhook callback URL<input readonly value="{{ $snapchatWebhookUrl }}"></label>
                    <p>Webhook status: <strong>{{ $snapchatSettings->integration_id && $snapchatSettings->webhook_secret ? 'Configured' : 'Not configured' }}</strong></p>
                    <p class="muted">Current form: {{ $snapchatSettings->form_name }} ({{ $snapchatSettings->form_id }}) · Ad account {{ $snapchatSettings->ad_account_id }}</p>
                @endif
                @can('social.settings.manage')
                    <form method="post" action="{{ route('social.settings.snapchat-leads.update') }}" class="stack-form mt-3">
                        @csrf
                        @method('put')
                        <label>Snapchat Marketing API access token<input type="password" name="access_token" maxlength="5000" autocomplete="new-password" placeholder="{{ $snapchatSettings ? 'Leave blank to keep saved token' : 'Paste an approved Snapchat Marketing API token' }}" @required(!$snapchatSettings)></label>
                        <label>Snapchat Ad Account ID<input name="ad_account_id" value="{{ $snapchatSettings?->ad_account_id }}" required maxlength="64"></label>
                        <label>Lead Generation Form ID<input name="form_id" value="{{ $snapchatSettings?->form_id }}" required maxlength="64"></label>
                        <label>Lead Generation Form name<input name="form_name" value="{{ $snapchatSettings?->form_name }}" required maxlength="160"></label>
                        <button class="button button-primary">{{ $snapchatSettings?->integration_id ? 'Update Snapchat Lead Ads' : 'Connect Snapchat form' }}</button>
                    </form>
                    @if($snapchatSettings)
                        <form method="post" action="{{ route('social.settings.snapchat-leads.destroy') }}" onsubmit="return confirm('Delete this Snapchat webhook integration?')" class="mt-3">
                            @csrf
                            @method('delete')
                            <button class="button">Disconnect Snapchat</button>
                        </form>
                    @endif
                @endcan
                <p class="muted">Use a Snapchat Ads API token with Organization Admin access to the ad account. The callback must be publicly reachable over HTTPS. Snapchat lead retries are deduplicated by lead ID.</p>
            </div>
        </div>
    </dialog>
@endif
</x-layouts.app>
