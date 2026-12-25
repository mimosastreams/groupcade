<?php
// Run: php plugin/tests/filter-test.php plugin/groupcade/includes/class-gc-filter.php
define('ABSPATH','/');
function wp_strip_all_tags($s){return strip_tags($s);}
function remove_accents($s){ return iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$s); }
require $argv[1];
$block = ['nigger','N1GG3R','n i g g e r','niiiigga','faggot','you fag','spic','Spiiic','kike','chink','gook','beaner','tranny','retard','kys','KKK','1488','heil hitler','dyke','coon','wetback','f@ggot','sand nigger','kkkk','KKKs','cooon'];
$allow = ['fuck','shit','motherfucker','bitch','asshole','cunt','dick','pussy','Scunthorpe','spicy','spice','therapist','Niger','Nigeria','Van Dyke','Maine coon','raccoon','Hitler','Nazi Germany','Japan','googol','retardant','snigger','Dylan','Shitty Steve','tokyo','skys','Pakistan','cocoon','king','a king','King','frog king','kings','k','kk','ks','con','cons'];
$bad=0;
foreach($block as $t) if(!GC_Filter::blocked($t)){echo "MISSED: $t\n";$bad++;}
foreach($allow as $t) if(GC_Filter::blocked($t)){echo "WRONGLY BLOCKED: $t\n";$bad++;}
// Every Scribble Squad answer, and every Phony Baloney prompt, must be allowed (2026-12-24: "a king" was refused).
foreach(['scribble','baloney','charades'] as $g) foreach(file(__DIR__."/../groupcade/games/$g/data/prompts.txt") as $l) {
  if(trim($l)===''||trim($l)[0]==='#') continue;
  foreach(preg_split('/[|;]/',$l) as $w){ $w=trim($w); foreach([$w,preg_replace('/^(a|an|the) /i','',$w)] as $x) if(GC_Filter::blocked($x)){echo "WRONGLY BLOCKED ($g): $x\n";$bad++;} }
}
echo $bad ? "$bad problems\n" : "all ok\n";
