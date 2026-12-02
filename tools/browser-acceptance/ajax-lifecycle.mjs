// Passive observation only: do not issue requests or inspect request contents.
export function ajaxLifecycle(origin){
 const pending=new Map();
 let completed=0,failed=0,blocked=0,observed=0;
 const eligible=request=>{
  try{return ['xhr','fetch'].includes(request.resourceType())&&new URL(request.url()).origin===origin;}
  catch{return false;}
 };
 return {
  start(request){
   if(!eligible(request)||pending.has(request))return;
   pending.set(request,{blocked:false,error:false});observed++;
  },
  response(request,status){const entry=pending.get(request);if(entry&&status>=400)entry.error=true;},
  blocked(request){
   if(!eligible(request))return;
   if(!pending.has(request)){pending.set(request,{blocked:true,error:false});observed++;}
   else pending.get(request).blocked=true;
  },
  end(request,error=false){
   const entry=pending.get(request);if(!entry)return;
   pending.delete(request);
   if(entry.blocked)blocked++;else if(entry.error||error)failed++;else completed++;
  },
  snapshot(){
   return {observed,completed,failed,blocked,pending:pending.size,
    state:failed?'failed':pending.size?'pending':blocked?'unresolved':observed?'network_complete':'not_observed'};
  }
 };
}
