<?php

namespace App\Http\Controllers;

use App\Domain\Administration\Modules;
use App\Domain\Administration\Settings;
use App\Domain\Administration\AdminAudit;
use App\Domain\CRM\LeadService;
use App\Models\MarketingCampaign;
use App\Models\FacebookLeadPage;
use App\Models\FacebookLeadSettings;
use App\Models\GoogleAdsLeadSettings;
use App\Models\LinkedInLeadAppSettings;
use App\Models\LinkedInLeadSettings;
use App\Models\SnapchatLeadSettings;
use App\Models\WhatsAppBusinessNumber;
use App\Models\SmsConsent;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SocialMediaController extends Controller
{
    private function context(Request $request, string $permission = 'social.view'): int
    {
        abort_unless(app(Modules::class)->enabled('social_media'), 404);
        $user = $request->user();
        $categoryPermissions = collect(['lead_capture', 'crm_import', 'analytics', 'seo_insights', 'advertising', 'social_analytics', 'platform_api'])
            ->flatMap(fn ($category) => ["integrations.category.{$category}.view", "integrations.category.{$category}.manage"])
            ->all();
        $hasCategoryGrants = $user->canAny($categoryPermissions);
        $permitted = $user->can($permission);
        if ($permission === 'social.settings.manage') {
            $permitted = $user->canAny(['integrations.manage', 'integrations.category.lead_capture.manage'])
                || ($permitted && ! $hasCategoryGrants);
        }
        abort_unless($user->isSuperAdmin() || $permitted, 403);
        $organizationId = (int) $request->user()->active_organization_id;
        abort_unless($organizationId && $request->user()->canAccessOrganization($organizationId), 403);
        return $organizationId;
    }

    private function page(Request $request, string $section, array $data = [], string $permission = 'social.view')
    {
        $this->context($request, $permission);
        return view('social-media.workspace', ['section' => $section, ...$data]);
    }

    public function dashboard(Request $request)
    {
        $org = $this->context($request);
        $stats = [
            'accounts' => DB::table('social_accounts')->where('organization_id',$org)->count(),
            'inbox' => DB::table('social_inbox_items')->where('organization_id',$org)->where('kind','conversation')->whereIn('status',['new','in_progress'])->count(),
            'planned_posts' => DB::table('social_posts')->where('organization_id',$org)->whereNotNull('planned_for')->whereNotIn('status',['rejected'])->count(),
            'pending' => DB::table('social_posts')->where('organization_id',$org)->where('status','pending_approval')->count(),
            'leads' => DB::table('leads')->where('organization_id',$org)->whereIn('source',['social','linkedin','snapchat'])->count(),
        ];
        $posts = DB::table('social_posts')->where('organization_id',$org)->orderByDesc('created_at')->limit(6)->get();
        $inbox = DB::table('social_inbox_items')->where('organization_id',$org)->whereIn('kind',['conversation','comment','mention'])->orderByDesc('received_at')->limit(8)->get();
        return $this->page($request,'Social Media Dashboard',compact('stats','posts','inbox'));
    }

    public function accounts(Request $request)
    {
        $org = $this->context($request);
        $accounts = DB::table('social_accounts')->where('organization_id',$org)->orderBy('platform')->orderBy('account_name')->get();
        return $this->page($request,'Connected Accounts',compact('accounts'));
    }

    public function accountStore(Request $request)
    {
        $org = $this->context($request,'social.accounts.manage');
        $data = $request->validate(['platform'=>['required',Rule::in(['facebook','instagram','linkedin','x','tiktok','youtube','other'])],'account_name'=>['required','string','max:160'],'handle'=>['nullable','string','max:160'],'permission_notes'=>['nullable','string','max:3000']]);
        DB::table('social_accounts')->insert([...$data,'organization_id'=>$org,'connection_status'=>'not_connected','created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Social account profile saved as not connected. Platform authorization is not configured.');
    }

    public function inbox(Request $request) { return $this->inboxPage($request,'conversation','Unified Social Inbox'); }
    public function engagement(Request $request) { return $this->inboxPage($request,'comment','Comments & Engagement'); }
    public function listening(Request $request) { return $this->inboxPage($request,'mention','Social Listening'); }

    private function inboxPage(Request $request, string $kind, string $title)
    {
        $org = $this->context($request);
        $items = DB::table('social_inbox_items')->where('organization_id',$org)->where('kind',$kind)->orderByRaw("CASE WHEN status IN ('responded','closed') THEN 1 ELSE 0 END")->orderByDesc('received_at')->paginate(30)->withQueryString();
        $users = $this->members($org);
        return $this->page($request,$title,compact('items','users','kind'));
    }

    public function inboxStore(Request $request)
    {
        $org = $this->context($request,'social.inbox.manage');
        $data = $request->validate(['kind'=>['required',Rule::in(['conversation','comment','mention'])],'platform'=>['required',Rule::in(['facebook','instagram','linkedin','x','tiktok','youtube','other'])],'external_reference'=>['nullable','string','max:180'],'author_name'=>['nullable','string','max:180'],'subject'=>['nullable','string','max:255'],'body'=>['required','string','max:10000'],'received_at'=>['nullable','date'],'tags'=>['nullable','string','max:1000']]);
        $tags = collect(explode(',',(string)($data['tags'] ?? '')))->map(fn($tag)=>trim($tag))->filter()->unique()->values()->all();
        $id = DB::table('social_inbox_items')->insertGetId(['organization_id'=>$org,'kind'=>$data['kind'],'platform'=>$data['platform'],'external_reference'=>$data['external_reference'] ?? null,'author_name'=>$data['author_name'] ?? null,'subject'=>$data['subject'] ?? null,'body'=>$data['body'],'status'=>'new','tags'=>json_encode($tags),'received_at'=>$data['received_at'] ?? now(),'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        $rule = DB::table('social_automation_rules')->where('organization_id',$org)->where('trigger_kind',$data['kind'])->where('is_active',true)->whereNotNull('assign_to_id')->orderBy('id')->get()->first(fn($rule)=>blank($rule->match_text) || str_contains(mb_strtolower($data['body']),mb_strtolower($rule->match_text)));
        if ($rule) DB::table('social_inbox_items')->where('id',$id)->update(['assigned_to_id'=>$rule->assign_to_id,'status'=>'in_progress','updated_at'=>now()]);
        return back()->with('success','Social item saved locally.'.($rule ? ' An active assignment rule assigned it.' : ' No platform event was received or sent.'));
    }

    public function inboxUpdate(Request $request, int $item)
    {
        $org = $this->context($request,'social.inbox.manage');
        $record = DB::table('social_inbox_items')->where('organization_id',$org)->find($item);
        abort_if(! $record,404);
        $data = $request->validate(['status'=>['required',Rule::in(['new','in_progress','responded','escalated','closed'])],'assigned_to_id'=>['nullable','integer',Rule::exists('users','id')->where('status','active')]]);
        if (! empty($data['assigned_to_id'])) abort_unless(User::whereKey($data['assigned_to_id'])->whereHas('organizations',fn($q)=>$q->where('organizations.id',$org))->exists(),422,'Assignee must be an active organization member.');
        DB::table('social_inbox_items')->where('id',$item)->update([...$data,'updated_at'=>now()]);
        return back()->with('success','Social item assignment and status updated.');
    }

    public function reply(Request $request, int $item)
    {
        $org = $this->context($request,'social.inbox.manage');
        $record = DB::table('social_inbox_items')->where('organization_id',$org)->find($item);
        abort_if(! $record,404);
        $data = $request->validate(['response_note'=>['required','string','max:5000']]);
        DB::table('social_inbox_items')->where('id',$item)->update(['response_note'=>$data['response_note'],'status'=>'responded','responded_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Response recorded internally. It was not sent to the social platform.');
    }

    public function posts(Request $request)
    {
        $org = $this->context($request);
        $posts = DB::table('social_posts')->where('organization_id',$org)->orderByDesc('created_at')->paginate(30)->withQueryString();
        $accounts = DB::table('social_accounts')->where('organization_id',$org)->orderBy('platform')->get();
        $campaigns = MarketingCampaign::where('organization_id',$org)->orderBy('name')->get();
        $users = $this->members($org);
        return $this->page($request,'Posts & Publishing',compact('posts','accounts','campaigns','users'));
    }

    public function postStore(Request $request)
    {
        $org = $this->context($request,'social.posts.manage');
        $data = $request->validate(['title'=>['required','string','max:180'],'body'=>['required','string','max:10000'],'account_id'=>['nullable','integer',Rule::exists('social_accounts','id')->where('organization_id',$org)],'campaign_id'=>['nullable','integer',Rule::exists('marketing_campaigns','id')->where('organization_id',$org)],'owner_id'=>['nullable','integer',Rule::exists('users','id')->where('status','active')],'planned_for'=>['nullable','date','after_or_equal:now']]);
        if (! empty($data['owner_id'])) abort_unless(User::whereKey($data['owner_id'])->whereHas('organizations',fn($q)=>$q->where('organizations.id',$org))->exists(),422,'Post owner must be an active organization member.');
        DB::table('social_posts')->insert(['organization_id'=>$org,'account_id'=>$data['account_id'] ?? null,'campaign_id'=>$data['campaign_id'] ?? null,'title'=>$data['title'],'body'=>$data['body'],'planned_for'=>$data['planned_for'] ?? null,'status'=>'draft','owner_id'=>$data['owner_id'] ?? null,'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Social post saved as a draft. This workspace does not publish posts to platforms.');
    }

    public function postSubmit(Request $request, int $post)
    {
        $org = $this->context($request,'social.posts.manage');
        $record = DB::table('social_posts')->where('organization_id',$org)->find($post);
        abort_if(! $record,404);
        abort_unless(in_array($record->status,['draft','rejected'],true),422,'Only drafts or rejected posts can be submitted.');
        DB::table('social_posts')->where('id',$post)->update(['status'=>'pending_approval','review_comment'=>null,'updated_at'=>now()]);
        return back()->with('success','Post submitted for internal approval.');
    }

    public function postDecision(Request $request, int $post)
    {
        $org = $this->context($request,'social.posts.approve');
        $record = DB::table('social_posts')->where('organization_id',$org)->find($post);
        abort_if(! $record,404);
        abort_unless($record->status==='pending_approval',422,'This post is not awaiting approval.');
        $data = $request->validate(['decision'=>['required',Rule::in(['approved','rejected'])],'review_comment'=>['nullable','string','max:3000']]);
        DB::table('social_posts')->where('id',$post)->update(['status'=>$data['decision'],'reviewed_by'=>$request->user()->id,'review_comment'=>$data['review_comment'] ?? null,'updated_at'=>now()]);
        return back()->with('success','Internal post decision recorded. Approval does not publish the post.');
    }

    public function calendar(Request $request)
    {
        $org=$this->context($request);
        $posts=DB::table('social_posts')->where('organization_id',$org)->whereNotNull('planned_for')->orderBy('planned_for')->limit(200)->get();
        return $this->page($request,'Content Calendar',compact('posts'));
    }

    public function leads(Request $request)
    {
        $org=$this->context($request);
        abort_unless(app(Modules::class)->enabled('crm') && ($request->user()->isSuperAdmin() || $request->user()->can('leads.view')),403,'CRM access is required to view social leads.');
        $leads=DB::table('leads')->where('organization_id',$org)->whereIn('source',['social','linkedin','snapchat'])->orderByDesc('created_at')->paginate(25)->withQueryString();
        return $this->page($request,'Social Leads',compact('leads'));
    }

    public function leadStore(Request $request, LeadService $service)
    {
        $org=$this->context($request,'social.leads.capture');
        abort_unless(app(Modules::class)->enabled('crm') && ($request->user()->isSuperAdmin() || $request->user()->can('leads.create')),403,'CRM lead creation access is required.');
        $data=$request->validate(['first_name'=>['required','string','max:100'],'last_name'=>['required','string','max:100'],'email'=>['nullable','required_without:phone','email','max:255'],'phone'=>['nullable','required_without:email','string','max:50'],'company_name'=>['nullable','string','max:255'],'platform'=>['required',Rule::in(['facebook','instagram','linkedin','x','tiktok','youtube','other'])],'source_detail'=>['nullable','string','max:255'],'email_consent'=>['nullable','accepted'],'sms_consent'=>['nullable','accepted']]);
        $lead=$service->create(['organization_id'=>$org,'first_name'=>$data['first_name'],'last_name'=>$data['last_name'],'email'=>$data['email'] ?? null,'phone'=>$data['phone'] ?? null,'company_name'=>$data['company_name'] ?? null,'source'=>'social','source_detail'=>'Social '.$data['platform'].(!empty($data['source_detail']) ? ': '.$data['source_detail'] : '')],$request->user());
        if (!empty($data['email_consent']) && !empty($data['email'])) DB::table('marketing_consents')->updateOrInsert(['organization_id'=>$org,'channel'=>'email','destination'=>mb_strtolower($data['email'])],['lead_id'=>$lead->id,'status'=>'opted_in','source'=>'Social lead intake','consented_at'=>now(),'withdrawn_at'=>null,'updated_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        if (!empty($data['sms_consent']) && !empty($data['phone'])) {
            $phone=preg_replace('/[^0-9+]/','',$data['phone']);
            DB::table('marketing_consents')->updateOrInsert(['organization_id'=>$org,'channel'=>'sms','destination'=>$phone],['lead_id'=>$lead->id,'status'=>'opted_in','source'=>'Social lead intake','consented_at'=>now(),'withdrawn_at'=>null,'updated_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            SmsConsent::updateOrCreate(['organization_id'=>$org,'phone'=>$phone],['name'=>$lead->full_name,'source'=>'Social lead intake','status'=>'opted_in','consented_at'=>now(),'opted_out_at'=>null,'updated_by'=>$request->user()->id]);
        }
        return back()->with('success','Social lead created in CRM. Contact consent was recorded only when explicitly provided.');
    }

    public function campaigns(Request $request)
    {
        $org=$this->context($request);
        $campaigns=MarketingCampaign::where('organization_id',$org)->withCount(['tasks','landingPages'])->latest()->paginate(25)->withQueryString();
        return $this->page($request,'Campaign Management',compact('campaigns'));
    }

    public function assets(Request $request)
    {
        $org=$this->context($request);
        $assets=DB::table('social_assets')->where('organization_id',$org)->orderByDesc('created_at')->paginate(30)->withQueryString();
        return $this->page($request,'Content Library',compact('assets'));
    }

    public function assetStore(Request $request)
    {
        $org=$this->context($request,'social.assets.manage');
        $data=$request->validate(['title'=>['required','string','max:180'],'asset'=>['required','file','max:20480','mimes:jpg,jpeg,png,gif,webp,mp4,pdf,txt'],'tags'=>['nullable','string','max:1000'],'usage_rights'=>['required','string','max:3000']]);
        $file=$data['asset'];$path=$file->store('social-media/'.$org,'local');
        DB::table('social_assets')->insert(['organization_id'=>$org,'title'=>$data['title'],'original_name'=>basename($file->getClientOriginalName()),'mime_type'=>$file->getMimeType() ?: 'application/octet-stream','size_bytes'=>$file->getSize(),'storage_path'=>$path,'tags'=>json_encode(collect(explode(',',(string)($data['tags'] ?? '')))->map(fn($tag)=>trim($tag))->filter()->unique()->values()),'usage_rights'=>$data['usage_rights'],'approval_status'=>'pending_review','uploaded_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Asset uploaded to the private library, awaiting review.');
    }

    public function assetDownload(Request $request, int $asset)
    {
        $org=$this->context($request);
        $record=DB::table('social_assets')->where('organization_id',$org)->where('id',$asset)->first();
        abort_if(! $record,404);
        abort_unless(Storage::disk('local')->exists($record->storage_path),404);
        return Storage::disk('local')->download($record->storage_path,$record->original_name,['Content-Type'=>$record->mime_type,'X-Content-Type-Options'=>'nosniff']);
    }

    public function assignments(Request $request)
    {
        $org=$this->context($request);
        $items=DB::table('social_inbox_items')->where('organization_id',$org)->whereIn('status',['new','in_progress','escalated'])->orderByDesc('received_at')->paginate(25,['*'],'items')->withQueryString();
        $posts=DB::table('social_posts')->where('organization_id',$org)->whereIn('status',['draft','pending_approval','approved'])->orderByDesc('created_at')->orderByDesc('id')->paginate((int) app(Settings::class)->get('pagination', 15),['*'],'posts')->withQueryString();
        $users=$this->members($org);
        return $this->page($request,'Team Assignments',compact('items','posts','users'));
    }

    public function assign(Request $request)
    {
        $org=$this->context($request,'social.assignments.manage');
        $data=$request->validate(['record_type'=>['required',Rule::in(['inbox','post'])],'record_id'=>['required','integer'],'assigned_to_id'=>['required','integer',Rule::exists('users','id')->where('status','active')]]);
        abort_unless(User::whereKey($data['assigned_to_id'])->whereHas('organizations',fn($q)=>$q->where('organizations.id',$org))->exists(),422,'Assignee must be an active organization member.');
        $table=$data['record_type']==='inbox'?'social_inbox_items':'social_posts';
        $record=DB::table($table)->where('organization_id',$org)->where('id',$data['record_id'])->first();abort_if(! $record,404);
        DB::table($table)->where('id',$record->id)->update([$data['record_type']==='inbox'?'assigned_to_id':'owner_id'=>$data['assigned_to_id'],'updated_at'=>now()]);
        return back()->with('success','Social work assigned.');
    }

    public function approvals(Request $request)
    {
        $org=$this->context($request);
        $posts=DB::table('social_posts')->where('organization_id',$org)->where('status','pending_approval')->orderBy('created_at')->paginate(25)->withQueryString();
        return $this->page($request,'Approval Workflows',compact('posts'));
    }

    public function analytics(Request $request)
    {
        $org=$this->context($request,'social.analytics.view');
        $stats=['planned_posts'=>DB::table('social_posts')->where('organization_id',$org)->whereNotNull('planned_for')->count(),'approved_posts'=>DB::table('social_posts')->where('organization_id',$org)->whereIn('status',['approved','scheduled'])->count(),'inbox_items'=>DB::table('social_inbox_items')->where('organization_id',$org)->count(),'responses'=>DB::table('social_inbox_items')->where('organization_id',$org)->whereNotNull('responded_at')->count(),'social_leads'=>DB::table('leads')->where('organization_id',$org)->whereIn('source',['social','linkedin','snapchat'])->count(),'converted_leads'=>DB::table('leads')->where('organization_id',$org)->whereIn('source',['social','linkedin','snapchat'])->whereNotNull('converted_at')->count()];
        $platforms=DB::table('social_inbox_items')->where('organization_id',$org)->select('platform',DB::raw('count(*) as total'))->groupBy('platform')->orderByDesc('total')->get();
        return $this->page($request,'Social Analytics',['stats'=>$stats,'platformActivity'=>$platforms]);
    }

    public function automation(Request $request)
    {
        $org=$this->context($request);
        $rules=DB::table('social_automation_rules')->where('organization_id',$org)->orderBy('name')->get();$users=$this->members($org);
        return $this->page($request,'Automation Rules',compact('rules','users'));
    }

    public function ruleStore(Request $request)
    {
        $org=$this->context($request,'social.rules.manage');
        $data=$request->validate(['name'=>['required','string','max:160'],'trigger_kind'=>['required',Rule::in(['conversation','comment','mention'])],'match_text'=>['nullable','string','max:180'],'assign_to_id'=>['nullable','integer',Rule::exists('users','id')->where('status','active')]]);
        if(!empty($data['assign_to_id'])) abort_unless(User::whereKey($data['assign_to_id'])->whereHas('organizations',fn($q)=>$q->where('organizations.id',$org))->exists(),422,'Assignee must be an active organization member.');
        DB::table('social_automation_rules')->insert(['organization_id'=>$org,...$data,'is_active'=>$request->boolean('is_active'),'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Local social routing rule saved. It does not publish or send platform replies.');
    }

    public function settings(Request $request)
    {
        $this->context($request, 'social.settings.manage');

        return to_route('integrations.sections', ['section' => 'connectors']);
    }

    public function settingsUpdate(Request $request)
    {
        $org=$this->context($request,'social.settings.manage');
        $data=$request->validate(['default_platform'=>['required',Rule::in(['facebook','instagram','linkedin','x','tiktok','youtube','other'])],'reply_template'=>['nullable','string','max:3000']]);
        $settings=['default_platform'=>$data['default_platform'],'require_approval'=>$request->boolean('require_approval'),'reply_template'=>$data['reply_template'] ?? ''];
        $exists = DB::table('social_workspace_settings')->where('organization_id',$org)->exists();
        DB::table('social_workspace_settings')->updateOrInsert(['organization_id'=>$org],['settings'=>json_encode($settings),'updated_by'=>$request->user()->id,...(! $exists ? ['created_at'=>now()] : []),'updated_at'=>now()]);
        return back()->with('success','Social workspace preferences saved.');
    }

    public function facebookSettingsUpdate(Request $request)
    {
        abort_unless(app(Modules::class)->enabled('social_media'),404);
        abort_unless($request->user()->isSuperAdmin(),403);

        $current=FacebookLeadSettings::query()->find(1);
        $data=$request->validate([
            'app_id'=>['nullable','string','regex:/^\d+$/','max:64'],
            'app_secret'=>[$current && filled($current->app_secret) ? 'nullable' : 'required','string','max:255'],
            'webhook_verify_token'=>[$current && filled($current->webhook_verify_token) ? 'nullable' : 'required','string','max:255'],
            'graph_api_version'=>['required','regex:/^v\d+\.\d+$/'],
        ]);
        $settings=$current ?? new FacebookLeadSettings(['id'=>1]);
        $old=['app_id'=>$current?->app_id,'app_secret_configured'=>filled($current?->app_secret),'webhook_verify_token_configured'=>filled($current?->webhook_verify_token),'graph_api_version'=>$current?->graph_api_version];
        if (filled($data['app_id'] ?? null)) $settings->app_id=$data['app_id'];
        if (filled($data['app_secret'] ?? null)) $settings->app_secret=$data['app_secret'];
        if (filled($data['webhook_verify_token'] ?? null)) $settings->webhook_verify_token=$data['webhook_verify_token'];
        $settings->graph_api_version=$data['graph_api_version'];
        $settings->updated_by=$request->user()->id;
        $settings->save();
        AdminAudit::record('admin.facebook_lead_settings.updated',FacebookLeadSettings::class,1,$old,[
            'app_id'=>$settings->app_id,
            'app_secret_configured'=>filled($settings->app_secret),
            'webhook_verify_token_configured'=>filled($settings->webhook_verify_token),
            'graph_api_version'=>$settings->graph_api_version,
        ],(int)$request->user()->active_organization_id);

        return back()->with('success','Facebook Lead Ads app settings saved. Saved secrets remain hidden.');
    }

    public function facebookSettingsDestroy(Request $request)
    {
        abort_unless(app(Modules::class)->enabled('social_media'),404);
        abort_unless($request->user()->isSuperAdmin(),403);
        $settings=FacebookLeadSettings::query()->findOrFail(1);
        $old=['app_secret_configured'=>filled($settings->app_secret),'webhook_verify_token_configured'=>filled($settings->webhook_verify_token)];
        $settings->app_id=null;
        $settings->app_secret=null;
        $settings->webhook_verify_token=null;
        $settings->updated_by=$request->user()->id;
        $settings->save();
        AdminAudit::record('admin.facebook_lead_settings.cleared',FacebookLeadSettings::class,1,$old,[
            'app_secret_configured'=>false,
            'webhook_verify_token_configured'=>false,
        ],(int)$request->user()->active_organization_id);

        return back()->with('success','Facebook Lead Ads app credentials were removed.');
    }

    public function googleAdsSettingsUpdate(Request $request)
    {
        $org=$this->context($request,'social.settings.manage');
        $connectionId=$request->validate(['connection_id'=>['nullable','integer']])['connection_id'] ?? null;
        $current=$connectionId
            ? GoogleAdsLeadSettings::query()->where('organization_id',$org)->findOrFail($connectionId)
            : null;
        $data=$request->validate([
            'name'=>['nullable','string','max:160'],
            'webhook_key'=>[$current && filled($current->webhook_key) ? 'nullable' : 'required','string','max:255'],
        ]);
        $settings=$current ?? new GoogleAdsLeadSettings([
            'organization_id'=>$org,
            'webhook_id'=>(string)Str::uuid(),
            'created_by'=>$request->user()->id,
        ]);
        if (filled($data['name'] ?? null)) $settings->name=$data['name'];
        if (filled($data['webhook_key']??null)) $settings->webhook_key=$data['webhook_key'];
        $settings->updated_by=$request->user()->id;
        $settings->save();
        if (blank($settings->name)) {
            $settings->name='Google Ads Lead Form '.$settings->id;
            $settings->save();
        }
        AdminAudit::record('social.google_ads_leads.configured',GoogleAdsLeadSettings::class,$settings->id,null,[
            'organization_id'=>$org,
            'name'=>$settings->name,
            'webhook_key_configured'=>filled($settings->webhook_key),
        ],$org);

        return back()->with('success','Google Ads Lead Form webhook saved. The key is encrypted and will not be shown again.');
    }

    public function googleAdsSettingsDestroy(Request $request, int $connectionId)
    {
        $org=$this->context($request,'social.settings.manage');
        $settings=GoogleAdsLeadSettings::query()->where('organization_id',$org)->findOrFail($connectionId);
        AdminAudit::record('social.google_ads_leads.removed',GoogleAdsLeadSettings::class,$settings->id,null,[
            'organization_id'=>$org,
            'webhook_key_configured'=>filled($settings->webhook_key),
        ],$org);
        $settings->delete();

        return back()->with('success','Google Ads Lead Form webhook configuration removed.');
    }

    public function whatsappNumberStore(Request $request)
    {
        $org=$this->context($request,'social.settings.manage');
        $data=$request->validate([
            'phone_number_id'=>['required','string','regex:/^\d+$/','max:64',Rule::unique('whatsapp_business_numbers','phone_number_id')],
            'business_account_id'=>['nullable','string','regex:/^\d+$/','max:64'],
            'display_phone_number'=>['nullable','string','regex:/^[+0-9(). -]+$/','max:32'],
        ]);
        $number=WhatsAppBusinessNumber::create([
            ...$data,
            'organization_id'=>$org,
            'created_by'=>$request->user()->id,
            'updated_by'=>$request->user()->id,
        ]);
        AdminAudit::record('social.whatsapp_number.created',WhatsAppBusinessNumber::class,$number->id,null,[
            'organization_id'=>$org,
            'phone_number_id'=>$number->phone_number_id,
            'business_account_id'=>$number->business_account_id,
        ],$org);

        return back()->with('success','WhatsApp Business number mapped to this organization. Its first inbound conversation will create a CRM lead.');
    }

    public function whatsappNumberDestroy(Request $request, int $numberId)
    {
        $org=$this->context($request,'social.settings.manage');
        $number=WhatsAppBusinessNumber::query()->where('organization_id',$org)->findOrFail($numberId);
        AdminAudit::record('social.whatsapp_number.deleted',WhatsAppBusinessNumber::class,$number->id,null,[
            'organization_id'=>$org,
            'phone_number_id'=>$number->phone_number_id,
        ],$org);
        $number->delete();

        return back()->with('success','WhatsApp Business number mapping removed. Previously captured leads remain in CRM.');
    }

    public function linkedInAppSettingsUpdate(Request $request)
    {
        abort_unless(app(Modules::class)->enabled('social_media'),404);
        abort_unless($request->user()->isSuperAdmin(),403);

        $current=LinkedInLeadAppSettings::query()->find(1);
        $data=$request->validate([
            'app_secret'=>[$current && filled($current->app_secret) ? 'nullable' : 'required','string','max:255'],
        ]);
        if (blank($data['app_secret'] ?? null) && ! filled($current?->app_secret)) {
            return back()->withErrors(['app_secret'=>'LinkedIn app secret is required.']);
        }

        $settings=$current ?? new LinkedInLeadAppSettings(['id'=>1]);
        if (filled($data['app_secret'] ?? null)) {
            $settings->app_secret=$data['app_secret'];
        }
        $settings->updated_by=$request->user()->id;
        $settings->save();
        AdminAudit::record('admin.linkedin_lead_settings.updated',LinkedInLeadAppSettings::class,1,null,[
            'app_secret_configured'=>filled($settings->app_secret),
        ],(int)$request->user()->active_organization_id);

        return back()->with('success','LinkedIn app signing secret saved. Saved secrets remain hidden.');
    }

    public function linkedInSettingsUpdate(Request $request)
    {
        $org=$this->context($request,'social.settings.manage');
        abort_unless(filled(LinkedInLeadAppSettings::query()->find(1)?->app_secret),422,'An Administrator must configure the LinkedIn app signing secret first.');

        $connectionId=$request->validate(['connection_id'=>['nullable','integer']])['connection_id'] ?? null;
        $current=$connectionId
            ? LinkedInLeadSettings::query()->where('organization_id',$org)->findOrFail($connectionId)
            : null;
        $ownerUrnRule=Rule::unique('linkedin_lead_settings','owner_urn')
            ->where(fn ($query) => $query->where('organization_id',$org));
        if ($current) $ownerUrnRule->ignore($current->id);
        $data=$request->validate([
            'access_token'=>[$current && filled($current->access_token) ? 'nullable' : 'required','string','max:5000'],
            'owner_urn'=>['required','string','regex:/^urn:li:sponsoredAccount:\d+$/','max:120',$ownerUrnRule],
        ]);
        $token=filled($data['access_token'] ?? null) ? $data['access_token'] : $current?->access_token;
        $settings=$current ?? new LinkedInLeadSettings([
            'organization_id'=>$org,
            'webhook_id'=>(string)Str::uuid(),
            'webhook_key'=>Str::random(64),
            'created_by'=>$request->user()->id,
        ]);
        $ownerChanged=$current && $current->owner_urn!==$data['owner_urn'];

        if ($ownerChanged && filled($current->subscription_id)) {
            Http::acceptJson()
                ->withToken($current->access_token)
                ->withHeaders(['Linkedin-Version'=>'202611','X-Restli-Protocol-Version'=>'2.0.0'])
                ->connectTimeout(3)
                ->timeout(10)
                ->delete('https://api.linkedin.com/rest/leadNotifications/'.$current->subscription_id)
                ->throw();
            $settings->subscription_id=null;
        }

        $settings->access_token=$token;
        $settings->owner_urn=$data['owner_urn'];
        $settings->updated_by=$request->user()->id;
        $settings->save();

        if (blank($settings->subscription_id)) {
            $webhookUrl=route('api.webhooks.linkedin.leads.verify',[
                'webhookId'=>$settings->webhook_id,
                'key'=>$settings->webhook_key,
            ]);
            abort_unless(parse_url($webhookUrl,PHP_URL_SCHEME)==='https',422,'LinkedIn requires a publicly reachable HTTPS webhook URL. Set APP_URL to the deployed HTTPS origin.');
            $response=Http::acceptJson()
                ->withToken($settings->access_token)
                ->withHeaders([
                    'Linkedin-Version'=>'202611',
                    'X-Restli-Protocol-Version'=>'2.0.0',
                ])
                ->connectTimeout(3)
                ->timeout(10)
                ->post('https://api.linkedin.com/rest/leadNotifications',[
                    'webhook'=>$webhookUrl,
                    'owner'=>['sponsoredAccount'=>$settings->owner_urn],
                    'leadType'=>'SPONSORED',
                ])
                ->throw();
            $subscriptionId=$response->header('x-restli-id') ?: $response->json('id');
            abort_unless(is_string($subscriptionId) && $subscriptionId!=='',502,'LinkedIn did not return a lead notification subscription ID.');
            $settings->subscription_id=$subscriptionId;
            $settings->save();
        }

        AdminAudit::record('social.linkedin_leads.configured',LinkedInLeadSettings::class,$settings->id,null,[
            'organization_id'=>$org,
            'owner_urn'=>$settings->owner_urn,
            'subscription_configured'=>filled($settings->subscription_id),
        ],$org);

        return back()->with('success','LinkedIn Lead Sync is subscribed for this ad account. The access token is encrypted and will not be shown again.');
    }

    public function linkedInSettingsDestroy(Request $request, int $connectionId)
    {
        $org=$this->context($request,'social.settings.manage');
        $settings=LinkedInLeadSettings::query()->where('organization_id',$org)->findOrFail($connectionId);
        if (filled($settings->subscription_id)) {
            Http::acceptJson()
                ->withToken($settings->access_token)
                ->withHeaders(['Linkedin-Version'=>'202611','X-Restli-Protocol-Version'=>'2.0.0'])
                ->connectTimeout(3)
                ->timeout(10)
                ->delete('https://api.linkedin.com/rest/leadNotifications/'.$settings->subscription_id)
                ->throw();
        }
        AdminAudit::record('social.linkedin_leads.removed',LinkedInLeadSettings::class,$settings->id,null,[
            'organization_id'=>$org,
            'owner_urn'=>$settings->owner_urn,
        ],$org);
        $settings->delete();

        return back()->with('success','LinkedIn Lead Sync subscription removed.');
    }

    public function snapchatSettingsUpdate(Request $request)
    {
        $org=$this->context($request,'social.settings.manage');
        $connectionId=$request->validate(['connection_id'=>['nullable','integer']])['connection_id'] ?? null;
        $current=$connectionId
            ? SnapchatLeadSettings::query()->where('organization_id',$org)->findOrFail($connectionId)
            : null;
        $data=$request->validate([
            'access_token'=>[$current && filled($current->access_token) ? 'nullable' : 'required','string','max:5000'],
            'ad_account_id'=>['required','string','max:64'],
            'form_id'=>[
                'required',
                'string',
                'max:64',
                Rule::unique('snapchat_lead_settings','form_id')
                    ->where(fn ($query) => $query
                        ->where('organization_id',$org)
                        ->where('ad_account_id',$request->input('ad_account_id')))
                    ->ignore($current?->id),
            ],
            'form_name'=>['required','string','max:160'],
        ]);

        $token=filled($data['access_token'] ?? null) ? $data['access_token'] : $current?->access_token;
        $sameForm=$current
            && $current->ad_account_id===$data['ad_account_id']
            && $current->form_id===$data['form_id'];
        $settings=$current ?? new SnapchatLeadSettings([
            'organization_id'=>$org,
            'webhook_id'=>(string)Str::uuid(),
            'created_by'=>$request->user()->id,
        ]);

        if ($current && ! $sameForm && filled($current->integration_id)) {
            $deleteResponse=Http::acceptJson()
                ->withToken($current->access_token)
                ->connectTimeout(3)
                ->timeout(10)
                ->delete('https://adsapi.snapchat.com/v1/lead_gen/integrations/'.$current->integration_id)
                ->throw();
            $deleteStatus=$deleteResponse->json('request_status') ?? $deleteResponse->json('requestStatus');
            abort_unless($deleteStatus==='SUCCESS',502,'Snapchat did not confirm removal of the previous form webhook.');
            $settings->integration_id=null;
            $settings->webhook_secret=null;
        }

        $settings->access_token=$token;
        $settings->ad_account_id=$data['ad_account_id'];
        $settings->form_id=$data['form_id'];
        $settings->form_name=$data['form_name'];
        $settings->updated_by=$request->user()->id;
        $settings->save();

        if (blank($settings->integration_id)) {
            $webhookUrl=route('api.webhooks.snapchat.leads.receive',['webhookId'=>$settings->webhook_id]);
            abort_unless(parse_url($webhookUrl,PHP_URL_SCHEME)==='https',422,'Snapchat requires a publicly reachable HTTPS webhook URL. Set APP_URL to the deployed HTTPS origin.');
            $response=Http::acceptJson()
                ->withToken($settings->access_token)
                ->connectTimeout(3)
                ->timeout(10)
                ->post('https://adsapi.snapchat.com/v1/lead_gen/integrations/public_webhook',[
                    'webhook_integrations'=>[[
                        'form_id'=>$settings->form_id,
                        'webhook_url'=>$webhookUrl,
                    ]],
                ])
                ->throw();
            $result=$response->json('webhookIntegrations.0');
            $integration=is_array($result) ? ($result['webhookIntegration'] ?? null) : null;
            abort_unless(
                is_array($result)
                    && ($result['subRequestStatus'] ?? null)==='200'
                    && is_array($integration)
                    && is_string($integration['integrationId'] ?? null)
                    && is_string($integration['hmacSecret'] ?? null)
                    && ($integration['formId'] ?? null)===$settings->form_id
                    && ($integration['adAccountId'] ?? null)===$settings->ad_account_id,
                502,
                'Snapchat did not return webhook integration credentials.'
            );
            $settings->integration_id=$integration['integrationId'];
            $settings->webhook_secret=$integration['hmacSecret'];
            $settings->save();
        }

        AdminAudit::record('social.snapchat_leads.configured',SnapchatLeadSettings::class,$settings->id,null,[
            'organization_id'=>$org,
            'ad_account_id'=>$settings->ad_account_id,
            'form_id'=>$settings->form_id,
            'integration_configured'=>filled($settings->integration_id),
        ],$org);

        return back()->with('success','Snapchat Lead Ads webhook configured. Access and signing credentials are encrypted and will not be shown again.');
    }

    public function snapchatSettingsDestroy(Request $request, int $connectionId)
    {
        $org=$this->context($request,'social.settings.manage');
        $settings=SnapchatLeadSettings::query()->where('organization_id',$org)->findOrFail($connectionId);
        if (filled($settings->integration_id)) {
            $response=Http::acceptJson()
                ->withToken($settings->access_token)
                ->connectTimeout(3)
                ->timeout(10)
                ->delete('https://adsapi.snapchat.com/v1/lead_gen/integrations/'.$settings->integration_id)
                ->throw();
            $requestStatus=$response->json('request_status') ?? $response->json('requestStatus');
            abort_unless($requestStatus==='SUCCESS',502,'Snapchat did not confirm removal of the webhook integration.');
        }
        AdminAudit::record('social.snapchat_leads.removed',SnapchatLeadSettings::class,$settings->id,null,[
            'organization_id'=>$org,
            'ad_account_id'=>$settings->ad_account_id,
            'form_id'=>$settings->form_id,
        ],$org);
        $settings->delete();

        return back()->with('success','Snapchat Lead Ads webhook removed.');
    }

    public function facebookConnect(Request $request)
    {
        $organizationId=$this->context($request,'social.settings.manage');
        $settings=FacebookLeadSettings::query()->find(1);
        abort_unless(filled($settings?->app_id) && filled($settings?->app_secret),503,'Configure the Meta App ID and App Secret first.');
        $version=(string)$settings->graph_api_version;
        abort_unless(preg_match('/^v\d+\.\d+$/D',$version)===1,503,'The configured Facebook Graph API version is invalid.');

        $state=Str::random(64);
        $request->session()->put('social.facebook_oauth',[
            'state'=>$state,
            'user_id'=>(int)$request->user()->id,
            'organization_id'=>$organizationId,
            'expires_at'=>now()->addMinutes(10)->timestamp,
        ]);
        $authorizationUrl='https://www.facebook.com/'.$version.'/dialog/oauth?'.http_build_query([
            'client_id'=>$settings->app_id,
            'redirect_uri'=>route('social.settings.facebook-pages.oauth-callback'),
            'response_type'=>'code',
            'state'=>$state,
            'scope'=>'pages_show_list,leads_retrieval',
        ]);

        return redirect()->away($authorizationUrl);
    }

    public function facebookCallback(Request $request)
    {
        $flow=$request->session()->pull('social.facebook_oauth');
        $returnRoute='integrations.sections';
        $returnParameters=['section'=>'connectors'];
        $organizationId=(int)$request->user()->active_organization_id;
        $validState=is_array($flow)
            && ($flow['user_id']??null)===(int)$request->user()->id
            && ($flow['organization_id']??null)===$organizationId
            && ($flow['expires_at']??0)>=now()->timestamp
            && is_string($request->query('state'))
            && hash_equals((string)$flow['state'],$request->query('state'));
        if (!$validState || $request->filled('error') || !is_string($request->query('code'))) {
            return to_route($returnRoute, $returnParameters)->with('warning','Facebook connection was declined or expired. Start the connection again.');
        }

        $organizationId=$this->context($request,'social.settings.manage');
        $settings=FacebookLeadSettings::query()->find(1);
        if (!filled($settings?->app_id) || !filled($settings?->app_secret)) {
            return to_route($returnRoute, $returnParameters)->with('warning','Meta App settings are incomplete. Ask an Administrator to configure them.');
        }
        $version=(string)$settings->graph_api_version;
        if (preg_match('/^v\d+\.\d+$/D',$version)!==1) {
            return to_route($returnRoute, $returnParameters)->with('warning','The configured Facebook Graph API version is invalid.');
        }

        $redirectUri=route('social.settings.facebook-pages.oauth-callback');
        try {
            $tokenResponse=Http::acceptJson()
                ->asForm()
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions(['allow_redirects'=>false])
                ->post("https://graph.facebook.com/{$version}/oauth/access_token",[
                    'client_id'=>$settings->app_id,
                    'client_secret'=>$settings->app_secret,
                    'redirect_uri'=>$redirectUri,
                    'code'=>$request->query('code'),
                ]);
        } catch (ConnectionException) {
            return to_route($returnRoute, $returnParameters)->with('warning','Meta could not be reached to authorize this connection. Try again later.');
        }
        $userToken=$tokenResponse->json('access_token');
        if (!$tokenResponse->successful() || !is_string($userToken) || $userToken==='') {
            return to_route($returnRoute, $returnParameters)->with('warning','Meta could not authorize this connection. Confirm the app settings and try again.');
        }

        $pages=[];
        $after=null;
        for ($pageNumber=0;$pageNumber<20;$pageNumber++) {
            $query=['fields'=>'id,name,access_token','limit'=>100];
            if ($after) $query['after']=$after;
            try {
                $response=Http::acceptJson()
                    ->withToken($userToken)
                    ->connectTimeout(5)
                    ->timeout(15)
                    ->withOptions(['allow_redirects'=>false])
                    ->get("https://graph.facebook.com/{$version}/me/accounts",$query);
            } catch (ConnectionException) {
                return to_route($returnRoute, $returnParameters)->with('warning','Meta could not be reached to list Facebook Pages. Try again later.');
            }
            if (!$response->successful() || !is_array($response->json('data'))) {
                return to_route($returnRoute, $returnParameters)->with('warning','Meta could not list Pages for this account. Confirm Page access and required app permissions.');
            }

            foreach ($response->json('data') as $page) {
                if (!is_array($page)
                    || !is_string($page['id']??null)
                    || preg_match('/^\d+$/D',$page['id'])!==1
                    || !is_string($page['name']??null)
                    || !is_string($page['access_token']??null)
                    || $page['access_token']==='') {
                    continue;
                }
                $pages[$page['id']]=[
                    'page_id'=>$page['id'],
                    'page_name'=>mb_substr($page['name'],0,160),
                    'access_token'=>Crypt::encryptString($page['access_token']),
                ];
            }

            $after=$response->json('paging.cursors.after');
            if (!is_string($after) || $after==='') break;
        }

        $request->session()->put('social.facebook_discovery_pages',[
            'organization_id'=>$organizationId,
            'user_id'=>(int)$request->user()->id,
            'pages'=>array_values($pages),
        ]);
        if (!$pages) {
            return to_route($returnRoute, $returnParameters)->with('warning','No Facebook Pages were returned for this account. Confirm the account has Page access and try again.');
        }

        return to_route($returnRoute, $returnParameters)->with('success',count($pages).' Facebook Page(s) found. Select a Page to map it to this organization.');
    }

    public function facebookConnectPage(Request $request)
    {
        $organizationId=$this->context($request,'social.settings.manage');
        $discovery=$request->session()->get('social.facebook_discovery_pages',[]);
        abort_unless(($discovery['organization_id']??null)===$organizationId
            && ($discovery['user_id']??null)===(int)$request->user()->id,403,'Reconnect Facebook for the active organization before selecting a Page.');
        $discovered=$discovery['pages']??[];
        $availableIds=collect($discovered)->pluck('page_id')->filter(fn ($id)=>is_string($id))->all();
        $data=$request->validate([
            'page_id'=>['required','string','regex:/^\d+$/','max:64',Rule::in($availableIds),Rule::unique('facebook_lead_pages','page_id')],
        ]);
        $selected=collect($discovered)->firstWhere('page_id',$data['page_id']);
        abort_unless(is_array($selected) && is_string($selected['access_token']??null),422,'The selected Facebook Page is no longer available. Reconnect Facebook and try again.');

        $page=FacebookLeadPage::create([
            'organization_id'=>$organizationId,
            'page_id'=>$selected['page_id'],
            'page_name'=>$selected['page_name'],
            'access_token'=>Crypt::decryptString($selected['access_token']),
            'created_by'=>$request->user()->id,
            'updated_by'=>$request->user()->id,
        ]);
        AdminAudit::record('social.facebook_page.created',FacebookLeadPage::class,$page->id,null,[
            'organization_id'=>$organizationId,
            'page_id'=>$page->page_id,
            'page_name'=>$page->page_name,
            'connection_method'=>'facebook_oauth',
        ],$organizationId);

        $discovery['pages']=array_values(array_filter(
            $discovered,
            fn ($candidate)=>($candidate['page_id']??null)!==$page->page_id
        ));
        $request->session()->put('social.facebook_discovery_pages',$discovery);

        return to_route('integrations.sections', ['section' => 'connectors'])
            ->with('success','Facebook Page connected to this organization. Its Page access credential is encrypted.');
    }

    public function facebookPageStore(Request $request)
    {
        $org=$this->context($request,'social.settings.manage');
        $data=$request->validate([
            'page_id'=>['required','string','regex:/^\d+$/','max:64',Rule::unique('facebook_lead_pages','page_id')],
            'page_name'=>['required','string','max:160'],
            'access_token'=>['required','string','max:5000'],
        ]);
        $page=FacebookLeadPage::create([
            ...$data,
            'organization_id'=>$org,
            'created_by'=>$request->user()->id,
            'updated_by'=>$request->user()->id,
        ]);
        AdminAudit::record('social.facebook_page.created',FacebookLeadPage::class,$page->id,null,[
            'organization_id'=>$org,
            'page_id'=>$page->page_id,
            'page_name'=>$page->page_name,
        ],$org);

        return back()->with('success','Facebook Page connected to this organization. Its access credential is encrypted.');
    }

    public function facebookPageUpdate(Request $request, int $pageId)
    {
        $org=$this->context($request,'social.settings.manage');
        $page=FacebookLeadPage::query()->where('organization_id',$org)->findOrFail($pageId);
        $data=$request->validate([
            'page_name'=>['required','string','max:160'],
            'access_token'=>['nullable','string','max:5000'],
        ]);
        $old=['page_name'=>$page->page_name,'access_token_configured'=>filled($page->access_token)];
        $page->page_name=$data['page_name'];
        if (filled($data['access_token'] ?? null)) $page->access_token=$data['access_token'];
        $page->updated_by=$request->user()->id;
        $page->save();
        AdminAudit::record('social.facebook_page.updated',FacebookLeadPage::class,$page->id,$old,[
            'page_name'=>$page->page_name,
            'access_token_configured'=>filled($page->access_token),
        ],$org);

        return back()->with('success','Facebook Page settings saved. Its access credential remains hidden.');
    }

    public function facebookPageDestroy(Request $request, int $pageId)
    {
        $org=$this->context($request,'social.settings.manage');
        $page=FacebookLeadPage::query()->where('organization_id',$org)->findOrFail($pageId);
        AdminAudit::record('social.facebook_page.deleted',FacebookLeadPage::class,$page->id,null,[
            'organization_id'=>$org,
            'page_id'=>$page->page_id,
            'page_name'=>$page->page_name,
        ],$org);
        $page->delete();

        return back()->with('success','Facebook Page mapping removed. Previously captured leads remain in CRM.');
    }

    private function members(int $organizationId)
    {
        return User::where('status','active')->whereHas('organizations',fn($q)=>$q->where('organizations.id',$organizationId))->orderBy('name')->get();
    }
}
