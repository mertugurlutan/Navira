<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class GreeterScope {
 public function handle(Request $r,Closure $next){
  if($r->user()?->role==='greeter'){
   $allowed=($r->isMethod('GET')&&($r->is('api/v1/me')||$r->is('api/v1/greeter/jobs')))||($r->isMethod('POST')&&($r->is('api/v1/auth/logout')||preg_match('#^api/v1/greeter/jobs/[0-9]+/greet$#',$r->path())))||($r->isMethod('PUT')&&$r->is('api/v1/me/password'));
   abort_unless($allowed,403,'Karşılama görevlisi bu alana erişemez.');
  }
  return $next($r);
 }
}
