import * as SecureStore from 'expo-secure-store';
// Keep only the last viewed day's jobs, encrypted by the device keystore. No mutations queue offline.
const INDEX='artius_offline_index_v1';
async function clearStored(){
 try{const count=Number(await SecureStore.getItemAsync(INDEX)||0);await SecureStore.deleteItemAsync(INDEX);for(let i=0;i<Math.min(count,300);i++)await SecureStore.deleteItemAsync('artius_offline_'+i);}catch{}
}
async function saveStored(owner:string,date:string,jobs:unknown[]){
 try{
  const value=JSON.stringify({owner,date,jobs,savedAt:Date.now()}),chunks=value.match(/[\s\S]{1,1000}/g)||[];
  if(chunks.length>300)return;
  await clearStored();
  for(let i=0;i<chunks.length;i++)await SecureStore.setItemAsync('artius_offline_'+i,chunks[i]);
  await SecureStore.setItemAsync(INDEX,String(chunks.length));
 }catch{await clearStored();}
}
async function readStored(owner:string,date:string){
 try{
  const count=Number(await SecureStore.getItemAsync(INDEX)||0);if(!count||count>300)return null;
  let raw='';for(let i=0;i<count;i++)raw+=await SecureStore.getItemAsync('artius_offline_'+i)||'';
  const cache=JSON.parse(raw);if(cache.owner!==owner||cache.date!==date)return null;
  if(Date.now()-cache.savedAt>24*60*60*1000){await clearStored();return null;}
  return cache as {owner:string;date:string;jobs:any[];savedAt:number};
 }catch{return null;}
}

let queue: Promise<unknown> = Promise.resolve();
function serial<T>(action:()=>Promise<T>):Promise<T>{const result=queue.then(action,action);queue=result.catch(()=>{});return result;}
export const clearOffline=()=>serial(clearStored);
export const saveOffline=(owner:string,date:string,jobs:unknown[])=>serial(()=>saveStored(owner,date,jobs));
export const readOffline=(owner:string,date:string)=>serial(()=>readStored(owner,date));
