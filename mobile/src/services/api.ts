export class ApiError extends Error {
 constructor(message:string,public status:number){super(message);}
}
function apiUrl(){
 const url=(process.env.EXPO_PUBLIC_API_BASE||'').replace(/\/$/,'');
 if(!url)throw new Error('API adresi ayarlanmamış. EXPO_PUBLIC_API_BASE değerini yapılandırın.');
 if(!__DEV__&&!url.startsWith('https://'))throw new Error('Yayın sürümü HTTPS API adresi gerektirir.');
 return url;
}
export async function request(path:string,token?:string,method='GET',body?:unknown):Promise<any>{
 const headers:Record<string,string>={Accept:'application/json'};
 if(token)headers.Authorization=`Bearer ${token}`;
 if(body!==undefined)headers['Content-Type']='application/json';
 const url=apiUrl()+path;
 // Writes are never automatically retried: a timeout can occur after the server commits.
 for(let attempt=0;attempt<(method==='GET'?2:1);attempt++){
  const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),12000);
  try{
   const response=await fetch(url,{method,headers,signal:controller.signal,body:body===undefined?undefined:JSON.stringify(body)});
   const raw=await response.text();let data:any={};try{data=raw?JSON.parse(raw):{};}catch{throw new ApiError('Sunucudan geçersiz yanıt alındı.',502);}
   if(!response.ok)throw new ApiError(String((data.errors&&Object.values(data.errors).flat()[0])||data.message||`İstek başarısız (${response.status}).`),response.status);
   return data;
  }catch(e){
   if(e instanceof ApiError)throw e;
   if(method!=='GET'||attempt===1)throw new ApiError(method==='GET'?'Sunucuya bağlanılamadı. Bağlantınızı kontrol edin.':'Yanıt alınamadı. Tekrar kaydetmeden önce listeyi yenileyerek işlemin durumunu kontrol edin.',0);
  }finally{clearTimeout(timer);}
 }
}
export async function requestAllPages(path:string,token:string,perPage=100){
 let page=1,last=1;const rows:any[]=[];
 do{const result=await request(`${path}${path.includes('?')?'&':'?'}per_page=${perPage}&page=${page}`,token);rows.push(...(result.data||[]));last=result.meta?.last_page||1;page++;}while(page<=last);
 return rows;
}
