<?php
declare(strict_types=1);

use App\Services\MinCostMaxFlow;

require dirname(__DIR__) . '/public/index.php';
$solver=new MinCostMaxFlow();
echo "students,topics,supervisors,edges,assigned,median_ms,max_ms,peak_bytes\n";
foreach([10,50,100,500,1000] as $size) {
    $topics=$supervisors=$options=[];
    for($id=0;$id<$size;$id++) {
        $topic=$id+1;
        $lecturer=intdiv($id,5)+1;
        $topics[$topic]=1;
        $supervisors[$lecturer]['topics'][]=$topic;
        $supervisors[$lecturer]['capacity']=count($supervisors[$lecturer]['topics']);
        for($j=0;$j<3;$j++) {
            $choice=($id+$j)%$size+1;
            $options[$topic][$choice]=[0,(int)($j!==0),(int)($j!==1),(int)($j!==2),0,$id%11,$id%17,$choice];
        }
    }
    $timings=[];
    for($iteration=0;$iteration<3;$iteration++) {
        $start=hrtime(true);
        $assigned=$solver->solve($topics,$supervisors,$options);
        $timings[]=(hrtime(true)-$start)/1e6;
        if(count($assigned)!==$size) throw new RuntimeException('Incomplete matching');
    }
    sort($timings);
    printf("%d,%d,%d,%d,%d,%.3f,%.3f,%d\n",$size,count($topics),count($supervisors),$size*3,
        count($assigned),$timings[1],$timings[2],memory_get_peak_usage(true));
}
