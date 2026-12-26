'use strict';
// No Google or site connection. Execute the actual scripts in a sandbox with fake Apps Script services.
const fs=require('node:fs'), path=require('node:path'), vm=require('node:vm'), assert=require('node:assert/strict');
const source = () => fs.readFileSync(path.join(__dirname, 'Code.gs'),'utf8');
const checks=vm.createContext({});
vm.runInContext(source(),checks);
const mockError={error:{status:'INVALID_ARGUMENT',code:400,message:'sensitive-text',details:[{errorDetails:[{field:'media[0].media_format',code:2,message:'sensitive-text'},{field:'private-key',code:'SECRET'}]}]}};
assert.equal(checks.postFailureCodes_({getContentText:()=>JSON.stringify(mockError)}),'code=INVALID_ARGUMENT code=400 field=media[0].media_format code=2');
assert.equal(checks.postFailureCodes_({getContentText:()=>'<html>'}),'NO_FIELD');
{
 const site='twelor';
 const domain=site+'.jp', img='https://'+domain+'/wp-content/uploads/2026/12/GUEST-1.png';
 const shop={name:'locations/222',title:site==='twelor'?'ネイルサロン トゥエラ':'Fascina 池袋',
   websiteUri:'https://www.'+domain+'/',storefrontAddress:{regionCode:'JP',addressLines:[site==='twelor'?'豊島区西池袋５丁目２番３号':'豊島区池袋2-40-13 VORT池袋ビル']}};
 const other={...shop,name:'locations/333',websiteUri:'https://other.invalid'};
 const t=Math.floor(Date.now()/1000), props={}, calls=[], logs=[];
 const feed={site:domain,version:1,overflow:false,time:t-5,items:[]};
 let reject=false, pages=false;
 let googleShop=shop, trigger=null, lost=false, onVerify=null, hasLock=false, published=[];
 const prefix='accounts/111/locations/222/localPosts/';
 const add=(id,image=id===12?img:img.replace('1.png',id+'.png'))=>({id,image,category:'guest',title:id===12?'GUEST':'GUEST-'+id,description:'Design\n０３－１２３４－５６７８\nhttps://example.invalid',published:feed.time});
 const propsApi={getProperties:()=>({...props}),getProperty:k=>props[k],setProperty:(k,v)=>{props[k]=v},deleteProperty:k=>delete props[k]};
 const ctx=vm.createContext({
  console:{log:s=>logs.push(s)},
  PropertiesService:{getScriptProperties:()=>propsApi},
  LockService:{getScriptLock:()=>({tryLock:()=>!hasLock,releaseLock:()=>{}})},
  ScriptApp:{
    getOAuthToken:()=> 'test-only',
    newTrigger:h=>({timeBased(){return this},everyMinutes(n){assert.equal(n,5);return this},create(){
      trigger={getUniqueId:()=>'45',getHandlerFunction:()=>h};return trigger;}}),
    getProjectTriggers:()=>trigger?[trigger]:[],deleteTrigger:()=>{trigger=null}
  },
  UrlFetchApp:{fetch(url,opts){
    const target=new URL(url);
    const wp=target.hostname===domain;
    assert.equal(opts.followRedirects,false);assert.equal(opts.validateHttpsCertificates,true);
    assert.equal(opts.headers.Authorization,wp?undefined:'Bearer test-only');
    assert(wp || ['mybusiness.googleapis.com','mybusinessaccountmanagement.googleapis.com','mybusinessbusinessinformation.googleapis.com'].includes(target.hostname));
    const ok=x=>({getResponseCode:()=>200,getContentText:()=>JSON.stringify(x)});
    if(wp){assert.equal(target.pathname,'/guest-nail-feed/');assert.match(target.search,/^\?ts=\d{13}$/);assert.equal(opts.method,'get');return ok(feed);}
    if(target.pathname==='/v1/accounts')return ok({accounts:[{name:'accounts/111'}]});
    if(target.pathname==='/v1/accounts/111/locations')return ok({locations:[other,shop]});
    if(target.pathname==='/v1/locations/222'){if(onVerify)onVerify();return ok(googleShop);}
    assert.equal(target.pathname,'/v4/'+prefix.slice(0,-1));
    if(opts.method==='get'){
      if(!pages) return ok({localPosts:published});
      if(!target.searchParams.get('pageToken'))return ok({localPosts:published.slice(0,1),nextPageToken:'page/+ 2'});
      assert.equal(target.searchParams.get('pageToken'),'page/+ 2');
      if(pages==='cycle')return ok({nextPageToken:'page/+ 2'});
      if(pages==='error')return {getResponseCode:()=>503};
      return ok({localPosts:published.slice(1)});
    }
    assert.equal(opts.method,'post');
    const body=JSON.parse(opts.payload);
    const id=body.callToAction.url.split('=').pop();
    assert.equal(JSON.parse(props['guest:'+domain+':post:'+id]).status,'CHECK');
    calls.push(body);
    if(reject)return {getResponseCode:()=>400,getContentText:()=>JSON.stringify(mockError)};
    const post={...body,name:prefix+calls.length,state:'PROCESSING'};
    published.push(post);
    if(lost)throw Error('ambiguous response');
    return ok(post);
  }}
 });
 vm.runInContext(source(),ctx);
 const listed={...shop,title:site==='twelor'?'【パラジェル専門】トゥエラ池袋ネイルサロン':'【パラジェル専門】ファッシーナ池袋西口',websiteUri:'https://'+domain+'/'};
 const matches=(...lines)=>ctx.isSalon_({...listed,storefrontAddress:{regionCode:'JP',locality:'豊島区',addressLines:lines}});
 if(site==='fascina'){
   assert(matches('池袋２丁目４０−13 ３F'));
   assert(matches('池袋２丁目４０−１３','３F'));
   assert(matches('池袋2-40-13　３階'));
   assert(matches('池袋 2 - 40 - 13  3 f'));
   assert(!matches('池袋2-40-133F'));
   assert(!matches('池袋2-40-133 3F'));
   assert(!matches('西池袋2-40-13 3F'));
   assert(!matches('東 池袋2-40-13 3F'));
   assert(!matches('池袋2-40-1 3F'));
   assert(!matches('池袋2-40-1', '3F'));
 }else{
   assert(matches('西池袋5-2-3 平凡立教前ビルA館6Ｆ'));
   assert(matches('西池袋5-2-3','6F'));
   assert(!matches('西池袋5-2-36F'));
   assert(!matches('池袋5-2-3 6F'));
 }
 assert(!ctx.isSalon_({...shop,title:'ルティナ'}));
 assert(!ctx.isSalon_({...shop,websiteUri:'https://'+domain+'.example.org/'}));
 assert(!ctx.isSalon_({...shop,storefrontAddress:{...shop.storefrontAddress,regionCode:'US'}}));
 const poll=()=>ctx.pollGuest({triggerUid:'45'});
 feed.items=[add(11)];
 poll();assert.equal(calls.length,0);
 assert.throws(ctx.startAutoPost,/checkSetup/);
 ctx.checkSetup();ctx.startAutoPost();poll();
 assert.throws(ctx.startAutoPost,/二重/);
 assert.equal(calls.length,0);
 feed.time=t;
 feed.items.push(add(12));
 ctx.pollGuest({triggerUid:'999'});assert.equal(calls.length,0);
 hasLock=true;assert.throws(poll,/同時/);hasLock=false;
 googleShop=other;assert.throws(poll,/店舗/);googleShop=shop;
 assert.equal(calls.length,0);
 poll();poll();
 assert.equal(calls.length,1);
 assert.deepEqual(calls[0],{languageCode:'ja',topicType:'STANDARD',summary:'GUEST\n\nDesign',media:[{mediaFormat:'PHOTO',sourceUrl:img}],
     callToAction:{actionType:'LEARN_MORE',url:'https://'+domain+'/gallery_guest_nail/list/?gbp_guest=12'}});
 feed.items[1].title='Edited';poll();assert.equal(calls.length,1);
 feed.items=[add(13,null),add(14,'https://other.invalid/wp-content/uploads/p.png')];
 assert.throws(poll,/画像/);poll();assert.equal(calls.length,1);
 assert(!ctx.photo_('https://'+domain+'/wp-content/uploads/%2e%2e/abc.png'));
 assert(!ctx.photo_('https://'+domain+'/wp-content/uploads/abc.webp'));
 assert(ctx.photo_('https://'+domain+'/wp-content/uploads/'+encodeURIComponent('GUEST＆ネイル')+'.png'));
 feed.items=[add(15)];
 onVerify=()=>{feed.items=[]};poll();onVerify=null;assert.equal(calls.length,1);
 feed.items=[add(16)];lost=true;
 assert.throws(poll,/自動再送/);lost=false;poll();assert.equal(calls.length,2);
 published[1].state='LIVE';ctx.reviewStatus();
 assert(logs.some(line=>line.includes('#16 LIVE')));
 delete props['guest:'+domain+':post:16'];poll();assert.equal(calls.length,2);
 feed.items=[{...add(17),category:'hand'}];assert.throws(poll,/配信/);
 feed.items=[add(17)];feed.site='other.jp';assert.throws(poll,/配信/);feed.site=domain;
 feed.overflow=true;assert.throws(poll,/件数/);feed.overflow=false;
 // Pages beyond the first, tracking parameters and external posts without CTA.
 feed.items=[add(18,img.replace('1.png','18.png'))];
 published.push({name:prefix+'remote18',state:'PROCESSING',callToAction:{url:'http://www.'+domain+'/gallery_guest_nail/list?src=gbp&gbp_guest=18&utm=1'}});
 pages=true;
 poll();assert.equal(calls.length,2);
 assert.equal(JSON.parse(props['guest:'+domain+':post:18']).status,'PROCESSING');
 feed.items=[{...add(19,img.replace('1.png','19.png')),title:'Manual'}];
 published.push({name:prefix+'manual',state:'LIVE',summary:'Manual\n\nDesign'});
 assert.throws(poll,/REVIEW/);assert.equal(calls.length,2);
 assert.equal(JSON.parse(props['guest:'+domain+':post:19']).status,'REVIEW');
 feed.items=[{...add(20,img.replace('1.png','20.png')),title:'Photo'}];
 published.push({name:prefix+'photo',state:'LIVE',media:[{sourceUrl:feed.items[0].image}]});
 assert.throws(poll,/REVIEW/);assert.equal(calls.length,2);
 assert.equal(JSON.parse(props['guest:'+domain+':post:20']).status,'REVIEW');
 feed.items=[{...add(21,img.replace('1.png','21.png')),title:'Cycle'}];
 pages='cycle';assert.throws(poll,/最後まで/);assert.equal(calls.length,2);
 pages='error';assert.throws(poll,/HTTP 503/);assert.equal(calls.length,2);
 pages=true;ctx.auditGuest();assert.equal(calls.length,2);assert(logs.some(l=>l.includes('AUDIT trigger=1 uid=true')));
 reject=true;assert.throws(poll,/HTTP 400/);reject=false;poll();
 assert.equal(JSON.parse(props['guest:'+domain+':post:21']).status,'HTTP400');assert.equal(calls.length,3);
 feed.items=[{...add(22,img.replace('1.png','22.png')),title:'Recovery'}];
 props['guest:'+domain+':post:22']=JSON.stringify({at:t,status:'READY'});
 poll();poll();assert.equal(calls.length,4);assert.equal(calls[3].media[0].mediaFormat,'PHOTO');
 ctx.stopAutoPost();poll();assert.equal(calls.length,4);
 ctx.startAutoPost();poll();assert.equal(calls.length,4);ctx.stopAutoPost();
 assert(!JSON.stringify([props,logs]).includes('test-only'));
 assert(!JSON.stringify(props).includes('Design'));
 console.log('PASS '+domain+': target, permissions, fresh-only, pause, exclusions, CTA, locking, withdrawal, timeouts and duplicate prevention');
}
