"""Read-only interpretation of independently collected Redis INFO snapshots."""
import re
from collections import defaultdict

READ={'get','mget','hget','hmget','hgetall','exists','ttl','pttl','strlen','scard','smembers','zrange','lrange'}
WRITE={'set','setex','psetex','setnx','mset','hset','hmset','incr','incrby','decr','decrby','expire','pexpire','persist','sadd','zadd','lpush','rpush'}
DELETE={'del','unlink','hdel','srem','zrem','lpop','rpop'}
INVALIDATE={'flushdb','flushall'}

def parse_info(raw):
    if not isinstance(raw,str) or len(raw)>262144:raise ValueError('REDIS_INFO_SIZE')
    identity=None;stats={}
    for line in raw.splitlines():
        if line.startswith('run_id:'):
            val=line.partition(':')[2]
            if identity is not None or not re.fullmatch('[a-f0-9]{40}',val):raise ValueError('REDIS_IDENTITY')
            identity=val
        elif line.startswith('cmdstat_'):
            key,sep,rest=line.partition(':')
            name=key[8:].lower()
            if not sep or not re.fullmatch(r'[a-z0-9_|-]{1,80}',name) or name in stats or len(stats)>=1000:raise ValueError('REDIS_COMMAND_ROW')
            fields=dict(p.split('=',1) for p in rest.split(',') if '=' in p)
            vals=[]
            for field in ('calls','rejected_calls','failed_calls'):
                v=fields.get(field)
                if not isinstance(v,str) or not re.fullmatch('[0-9]{1,18}',v):raise ValueError('REDIS_COUNTER')
                vals.append(int(v))
            stats[name]=tuple(vals)
    if identity is None:raise ValueError('REDIS_IDENTITY')
    return identity,stats

def compare_redis_window(before,after):
    a,x=parse_info(before);b,y=parse_info(after)
    if a!=b or any(k not in y or any(v<w for v,w in zip(y[k],old)) for k,old in x.items()):
        return {'contract':'mad4b.redis-service-window.v1','state':'UNRESOLVED','counts':None,'certifies_request_attribution':False,'certifies_successful_mutation':False}
    totals=defaultdict(lambda:[0,0,0])
    for key,values in y.items():
        category=('read' if key in READ else 'write' if key in WRITE else 'delete' if key in DELETE else 'invalidate' if key in INVALIDATE else 'other')
        for i,v in enumerate(values):totals[category][i]+=v-x.get(key,(0,0,0))[i]
    return {'contract':'mad4b.redis-service-window.v1','state':'OBSERVED','counts':{
        k:dict(zip(('calls','rejected','failed'),v)) for k,v in sorted(totals.items())},
        'certifies_request_attribution':False,'certifies_successful_mutation':False}

if __name__=='__main__':
    import argparse,json
    from pathlib import Path
    p=argparse.ArgumentParser()
    p.add_argument('--before',required=True,type=Path);p.add_argument('--after',required=True,type=Path)
    args=p.parse_args()
    if args.before.stat().st_size>262144 or args.after.stat().st_size>262144:raise ValueError('REDIS_INFO_SIZE')
    result=compare_redis_window(args.before.read_text(),args.after.read_text())
    print(json.dumps(result))
    raise SystemExit(result['state']!='OBSERVED')
