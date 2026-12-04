<?php
namespace App\Console\Commands;
use App\Models\Tenant;
use Illuminate\Console\Command;
class CheckCrmDocumentsCommand extends Command {
 protected $signature='crm:check-documents';protected $description='Refresh expiring vehicle and driver document alerts for each tenant';
 public function handle():int{foreach(Tenant::all() as $tenant)$tenant->run(fn()=>\App\Services\CrmExpiry::sync());$this->info('Belge uyarıları güncellendi.');return self::SUCCESS;}
}
