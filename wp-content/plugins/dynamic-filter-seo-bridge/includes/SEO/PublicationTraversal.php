<?php
namespace DynamicFilterSEOBridge\SEO;

/** Stream current eligible URLs. Manual profiles retain their legacy limits. */
final class PublicationTraversal {
    public static function eligible(iterable $profiles,int $manualLimit,callable $signatures,callable $evaluate):\Generator{
        $manualTotal=0;
        foreach($profiles as $profile){
            if(empty($profile['enabled'])||empty($profile['publication']['sitemap']))continue;
            $automatic=!empty($profile['publication']['auto_publish'])&&!empty($profile['publication']['metadata']);
            $profileLimit=max(1,min($manualLimit,(int)($profile['publication']['max_publication_urls']??100)));
            if(!$automatic&&$manualTotal>=$manualLimit)continue;
            $included=0;
            foreach($signatures($profile) as $signature){
                if(!$automatic&&($manualTotal>=$manualLimit||$included>=$profileLimit))break;
                $candidate=$evaluate($profile,(string)$signature);
                if(empty($candidate['sitemap_included']))continue;
                if(!$automatic){$manualTotal++;$included++;}
                yield $candidate;
            }
        }
    }

    public static function count(iterable $eligible,int $limit=PHP_INT_MAX):int{
        if($limit<=0)return 0;
        $count=0;foreach($eligible as $candidate){if(++$count>=$limit)break;}
        return $count;
    }

    /** Rebuild one page after conditional cleanup; bound synchronous repair
     * to one additional page traversal, not an inventory-wide scan. */
    public static function repairedPage(callable $select):array{
        $changed=false;
        $first=iterator_to_array($select($changed),false);
        if(!$changed)return $first;
        $changed=false;
        return iterator_to_array($select($changed),false);
    }

    public static function page(iterable $eligible,int $size,int $page):\Generator{
        $size=max(1,min(1000,$size));$page=max(1,$page);
        if($page-1>intdiv(PHP_INT_MAX,$size))return;
        $offset=($page-1)*$size;$seen=0;$emitted=0;
        foreach($eligible as $candidate){
            if($seen++<$offset)continue;
            yield $candidate;
            if(++$emitted>=$size)return;
        }
    }
}
