<?php
namespace Tests\Feature;

use App\Jobs\SendCrmAnnouncement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TenantTestCase;

class CrmAnnouncementsTest extends TenantTestCase
{
    public function test_admin_can_queue_announcements_but_operator_cannot_and_empty_audience_is_rejected(): void
    {
        Queue::fake();
        $admin = $this->makeUser('company_admin');
        $operator = $this->makeUser('operator');
        $this->actingAsTenantUser($admin)->postJson('/api/v1/crm/announcements',['audience'=>'driver','title'=>'Test','body'=>'Test mesajı'])->assertUnprocessable();
        $this->makeReadyDriver();
        $this->getJson('/api/v1/crm/announcements')->assertOk()->assertJsonPath('recipients.driver',1);
        $this->postJson('/api/v1/crm/announcements',['audience'=>'driver','title'=>'Test','body'=>'Test mesajı'])->assertStatus(202);
        Queue::assertPushed(SendCrmAnnouncement::class);
        $this->actingAsTenantUser($operator)->postJson('/api/v1/crm/announcements',['audience'=>'all','title'=>'Test','body'=>'Test'])->assertForbidden();
        $this->getJson('/api/v1/crm/announcements')->assertForbidden();
    }
    public function test_delivery_records_provider_outcome_without_repeating_accepted_announcements(): void
    {
        [$driver] = $this->makeReadyDriver();
        $id = $this->inTenant(fn () => DB::table('crm_announcements')->insertGetId(['audience'=>'driver','title'=>'Test','body'=>'Mesaj','created_by'=>$driver->id,'status'=>'queued','created_at'=>now(),'updated_at'=>now()]));
        $this->inTenant(fn () => (new SendCrmAnnouncement($id))->handle());
        $this->assertSame('accepted', $this->inTenant(fn () => DB::table('crm_announcements')->where('id',$id)->value('status')));
        $this->inTenant(fn () => (new SendCrmAnnouncement($id))->handle());
        Http::assertSentCount(1);
    }
}
