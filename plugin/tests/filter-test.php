<?php
// Run: php plugin/tests/filter-test.php plugin/groupcade/includes/class-gc-filter.php
define('ABSPATH','/');
function wp_strip_all_tags($s){return strip_tags($s);}
function remove_accents($s){ return iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$s); }
require $argv[1];
$block = ['nigger','N1GG3R','n i g g e r','niiiigga','faggot','you fag','spic','Spiiic','kike','chink','gook','beaner','tranny','retard','kys','KKK','1488','heil hitler','dyke','coon','wetback','f@ggot','sand nigger'];
$allow = ['fuck','shit','motherfucker','bitch','asshole','cunt','dick','pussy','Scunthorpe','spicy','spice','therapist','Niger','Nigeria','Van Dyke','Maine coon','raccoon','Hitler','Nazi Germany','Japan','googol','retardant','snigger','Dylan','Shitty Steve','tokyo','skys','Pakistan','cocoon'];
$bad=0;
foreach($block as $t) if(!GC_Filter::blocked($t)){echo "MISSED: $t\n";$bad++;}
foreach($allow as $t) if(GC_Filter::blocked($t)){echo "WRONGLY BLOCKED: $t\n";$bad++;}
echo $bad ? "$bad problems\n" : "all ok\n";
