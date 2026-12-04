const {test}=require('node:test'),assert=require('node:assert/strict');
const {propose,distance}=require('../app/planning-engine.js');
const settings={limit:2,hours:12,buffer:15,speed:50,road_factor:1.4};
const job=(id,time,end,lat=36,lng=30)=>({id,pickup_at:`2026-11-25T${time}:00+03:00`,deadline_at:`2026-11-25T${end}:00+03:00`,pickup_lat:lat,pickup_lng:lng,dropoff_lat:lat,dropoff_lng:lng});
test('nearby jobs group while distant deadhead requires a separate shift',()=>{const a=job(1,'10:00','11:00'),b=job(2,'11:30','12:30'),c=job(3,'13:00','14:00',41,29);const result=propose([c,a,b],settings);assert.deepEqual(result.groups.map(g=>g.map(j=>j.id)),[[1,2],[3]]);assert.ok(distance(a,c)>500);});
test('group limits leave overflow unassigned and unknown coordinates never imply zero travel',()=>{const a=job(1,'10:00','11:00'),b={...job(2,'11:30','12:30'),pickup_lat:null};const result=propose([a,b],{...settings,limit:1});assert.equal(result.groups.length,1);assert.deepEqual(result.unplaced.map(j=>j.id),[2]);});
test('long and invalid jobs remain unplaced; configuration validation is explicit',()=>{assert.equal(propose([job(1,'01:00','23:00')],settings).unplaced.length,1);assert.throws(()=>propose([],{...settings,speed:0}));});
