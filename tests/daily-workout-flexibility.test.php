<?php
declare(strict_types=1);
require __DIR__.'/../public/daily/_store.php';
require __DIR__.'/../public/daily/_ai.php';
require __DIR__.'/../public/daily/_workout-plan.php';
require __DIR__.'/../public/daily/_exercise-log.php';
$checks=0;
function check(bool $v,string $m):void{global $checks;if(!$v)throw new RuntimeException($m);$checks++;}
function rejects(callable $fn,string $m):void{try{$fn();}catch(DailyInput|DailyAiFailure $e){check(true,$m);return;}check(false,$m);}
$db=new PDO('sqlite::memory:',options:[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec(file_get_contents(__DIR__.'/../daily/schema.sql'));dailyAiSchema($db);
$clock=new DateTimeImmutable('2026-11-30T16:00:00+05:30');$date='2026-11-30';
$exercise=static fn($name)=>['name'=>$name,'sets'=>3,'reps'=>'8','load'=>null,'load_basis'=>'unknown','notes'=>null];
$plan=['kind'=>'lift','title'=>'Existing workout','reason'=>'Existing reason','venue'=>'Test gym','minutes'=>60,'exercises'=>[$exercise('Bench press'),$exercise('Lat pulldown')],'run'=>null,'notes'=>null];
dailyGeneratePlan($db,[],$clock,false,static fn()=>$plan,['exercise_count'=>2]);
$saved=dailySaveExercise($db,['date'=>$date,'name'=>'Bench press','venue'=>'Test gym','groups'=>[['weight'=>50,'reps'=>8,'sets'=>3,'weight_unit'=>'kg','weight_basis'=>'total']]],$date);
$original=$db->query('SELECT * FROM daily_notes')->fetchAll();
$extra=$plan;$extra['exercises']=[$exercise('Cable lateral raise'),$exercise('Triceps pushdown')];
$result=dailyGeneratePlan($db,[],$clock,true,static function($context)use($extra){
    check($context['append_count']===2 && count($context['current_plan']['exercises'])===2,'Only the requested extra exercises are generated');
    check($context['today_inputs']['exercise_count']===4,'Explicit target count reaches the model');
    check(count($context['days'][6]['completed'])>0,'Generation sees completed sets today');return $extra;
},['exercise_count'=>4],true);
check(count($result['plan']['exercises'])===4 && array_slice($result['plan']['exercises'],0,2)===$plan['exercises'],'Extension appends and preserves every original prescription');
check($original===$db->query('SELECT * FROM daily_notes')->fetchAll(),'Saved sets, revisions and raw notes are unchanged');
check(dailyWorkoutSession($db,$date)['exercises'][0]['saved']['id']===$saved['id'],'Previously logged exercise stays saved in the expanded session');
$called=false;dailyGeneratePlan($db,[],$clock,true,static function()use(&$called){$called=true;},['exercise_count'=>4],true);
check(!$called,'Repeating the same target count makes no AI call');
$bad=$extra;$bad['exercises']=[$exercise('Flat bench press')];
rejects(fn()=>dailyGeneratePlan($db,[],$clock,true,static fn()=>$bad,['exercise_count'=>5],true),'Equivalent duplicate exercises cannot be appended');
check(count(dailyReadPlan($db,$date)['plan']['exercises'])===4,'Rejected additions keep the old plan');
dailySaveExercise($db,['date'=>$date,'name'=>'Calf raise','groups'=>[['weight'=>20,'reps'=>12,'sets'=>2,'weight_unit'=>'kg','weight_basis'=>'total']]],$date);
$one=$extra;$one['exercises']=[$exercise('Leg curl')];
$six=dailyGeneratePlan($db,[],$clock,true,static function($context)use($one){check($context['append_count']===1,'Extra completed exercises count towards the requested total');return $one;},['exercise_count'=>6],true);
check(count(dailyWorkoutSession($db,$date)['exercises'])===6,'The combined planned and logged list reaches the requested total');
foreach([0,13,2.5] as $value)rejects(fn()=>dailyWorkoutInputs(['exercise_count'=>$value]),'Invalid exercise counts are rejected');
check(dailyWorkoutInputs(['effort'=>'intense','exercise_count'=>8])['exercise_count']===8,'Intensity does not cap the requested number of exercises');

$calls=0;$names=[['name'=>'KB halos','details'=>'8 kg x 8 reps'],['name'=>'Hip flexor kettle bell raise','details'=>null]];
$resolve=static function($items)use(&$calls){$calls++;return ['exercises'=>[['name'=>'KB halos','muscles'=>['shoulders','upper_back']],['name'=>'Hip flexor kettle bell raise','muscles'=>['hip_flexors']]]];};
$cache=dailyResolveMuscles($db,[],$names,$resolve);
dailyResolveMuscles($db,[],$names,$resolve);
check($calls===1,'A new exercise mapping is generated once and reused');
$mapped=dailyApplyMuscles([['type'=>'gym','name'=>'Kettlebell halos','details'=>null]],$cache);
check($mapped[0]['muscles']===['shoulders','upper_back'],'Common KB abbreviations reuse the saved mapping');
check(dailyApplyMuscles([['type'=>'gym','name'=>'KB halos','muscles'=>['abs']]],$cache)[0]['muscles']===['abs'],'An explicitly stored mapping takes precedence');
check(dailyWorkout(['type'=>'gym','name'=>'New movement','muscles'=>['quads','glutes']])['muscles']===['quads','glutes'],'LLM muscle fields survive log validation');
rejects(fn()=>dailyWorkout(['type'=>'gym','name'=>'New movement','muscles'=>['invented_muscle']]),'Only supported muscle IDs can be saved');
$before=$db->query('SELECT * FROM daily_notes')->fetchAll();dailyResolveMuscles($db,[],$names,$resolve);
check($before===$db->query('SELECT * FROM daily_notes')->fetchAll(),'Mapping historical names never reparses food or workouts');
echo "$checks checks passed.\n";
