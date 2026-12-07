<?php
/** Required viewport samples and generation-scoped evidence for existing recheck jobs. */
defined('ABSPATH') || exit;

final class MAD4B_SCP_Browser_Context_Coverage {
    public const CONTRACT='mad4b.browser-context-coverage.v1';

    public static function from_breakpoints(array $breakpoints,int $height=900): array {
        $invalid=['contract'=>self::CONTRACT,'complete'=>false,'viewports'=>[],'digest'=>null];
        if($height<1||$height>16384)return $invalid;
        $widths=[1280=>true];$native=[];
        foreach($breakpoints as $name=>$point){
            if(!is_string($name)||$name===''||!is_array($point))return $invalid;
            $value=$point['value']??null;$direction=$point['direction']??null;
            if(is_string($value)&&ctype_digit($value))$value=(int)$value;
            if(!is_int($value)||$value<2||$value>=16384||!in_array($direction,['min','max'],true))return $invalid;
            $native[$name]=['value'=>$value,'direction'=>$direction];
            // Both sides of the actual inclusive CSS boundary, not fixed device names.
            $widths[$value]=true;$widths[$direction==='max'?$value+1:$value-1]=true;
        }
        ksort($native,SORT_STRING);ksort($widths,SORT_NUMERIC);
        $views=[];
        foreach(array_keys($widths) as $width)$views[]=['width'=>$width,'height'=>$height];
        $plan=['contract'=>self::CONTRACT,'complete'=>true,'breakpoints'=>$native,'viewports'=>$views,
            'coverage_kind'=>'viewport_samples_not_full_behavior'];
        return $plan+['digest'=>hash('sha256',wp_json_encode($plan))];
    }

    public static function native_plan(): array {
        $invalid=['contract'=>self::CONTRACT,'complete'=>false,'viewports'=>[],'digest'=>null];
        $class='Elementor\\Plugin';
        if(!class_exists($class,false))return self::from_breakpoints([]);
        try {
            $manager=$class::$instance->breakpoints??null;
            if(!$manager||!is_callable([$manager,'get_active_breakpoints']))return $invalid;
            $points=$manager->get_active_breakpoints();
            if(!is_array($points))return $invalid;
            $breakpoints=[];
            foreach($points as $name=>$point){
                if(!is_callable([$point,'get_value'])||!is_callable([$point,'get_direction']))return $invalid;
                $breakpoints[$name]=['value'=>$point->get_value(),'direction'=>$point->get_direction()];
            }
            return self::from_breakpoints($breakpoints);
        }catch(Throwable $e){return $invalid;}
    }

    /** Resolve semantic layout limits from the same native breakpoint plan.
     * Additional active devices remain in the evidence matrix; unknown names
     * are not guessed to be mobile or tablet. */
    public static function responsive_limits(array $breakpoints): ?array {
        $plan=self::from_breakpoints($breakpoints);
        if(!$plan['complete'])return null;
        $points=$plan['breakpoints'];$limits=[];$previous=0;
        foreach(['mobile','mobile_extra','tablet','tablet_extra'] as $name){
            if(!isset($points[$name])){
                if($name==='mobile'||$name==='tablet')return null;
                continue;
            }
            $point=$points[$name];
            if($point['direction']!=='max'||$point['value']<=$previous)return null;
            $previous=$point['value'];
            $family=str_starts_with($name,'mobile')?'mobile':'tablet';
            $limits[$family]=$previous;
        }
        return ['mobile_max'=>$limits['mobile'],'tablet_max'=>$limits['tablet'],
            'mobile_query'=>'(max-width:'.$limits['mobile'].'px)',
            'tablet_query'=>'(max-width:'.$limits['tablet'].'px)',
            'breakpoint_digest'=>$plan['digest']];
    }

    public static function native_responsive_limits(): ?array {
        $plan=self::native_plan();
        return ($plan['complete']??false)===true?self::responsive_limits($plan['breakpoints']):null;
    }

    /** Planning only: never a performance certificate or runtime admission. */
    public static function mobile_critical_css_plan(array $breakpoints,?int $cap=null): ?array {
        $plan=self::from_breakpoints($breakpoints);
        if(!$plan['complete'])return null;
        $mobile=$plan['breakpoints']['mobile']??null;
        if(!is_array($mobile)||$mobile['direction']!=='max')return null;
        $native=$mobile['value'];$cap=$cap??$native;
        // Keep the existing measured optimization envelope. Wider devices
        // need an independently designed and qualified strategy.
        if($native<480||$native>1100||$cap<480||$cap>$native)return null;
        $widths=[320,390,414,$cap,$cap+1,$native,$native+1];
        $widths=array_values(array_unique($widths));sort($widths,SORT_NUMERIC);
        $result=['contract'=>'mad4b.mobile-critical-css.viewport-plan.v1',
            'native_mobile_breakpoint'=>$native,'critical_cap_px'=>$cap,
            'breakpoint_digest'=>$plan['digest'],'capture_widths'=>$widths,'qa_widths'=>$widths,
            'authorizing'=>false,'performance_certified'=>false];
        return $result+['digest'=>hash('sha256',wp_json_encode($result))];
    }

    public static function native_mobile_critical_css_plan(?int $cap=null): ?array {
        $plan=self::native_plan();
        return ($plan['complete']??false)===true?self::mobile_critical_css_plan($plan['breakpoints'],$cap):null;
    }

    public static function device(array $viewport): string {
        return 'viewport-'.$viewport['width'].'x'.$viewport['height'];
    }
    public static function key(string $page,string $device): string {
        return hash('sha256',wp_json_encode([$page,$device]));
    }

    /** Require the server's current viewport plan and the exact browser sample. */
    public static function receipt_device(array $input,string $page,array $plan): ?string {
        $recheck=$input['recheck']??null;$view=$recheck['viewport']??null;
        if(($plan['complete']??false)!==true||!is_array($recheck)||!is_array($view)||
            !is_string($plan['digest']??null)||($recheck['viewport_digest']??null)!==$plan['digest'])return null;
        if(!is_int($view['width']??null)||!is_int($view['height']??null))return null;
        $normalized=['width'=>$view['width'],'height'=>$view['height']];
        if(!in_array($normalized,$plan['viewports'],true))return null;
        $device=self::device($normalized);
        $snapshot=$input['component_instances']??null;$context=$snapshot['context']??null;
        if(!is_array($snapshot)||($snapshot['contract']??null)!=='mad4b.presentation-component-observation.v1'||
            !is_array($context)||($context['viewport']??null)!==$normalized||
            ($context['phase']??null)!=='initial_observation')return null;
        $checks=$input['checks']??null;
        if(!is_array($checks)||!$checks)return null;
        foreach($checks as $check)
            if(!is_array($check)||($check['page']??null)!==$page||($check['device']??null)!==$device)return null;
        return $device;
    }

    public static function page_covered(array $receipts,string $page,array $plan,int $requested): bool {
        if(($plan['complete']??false)!==true||empty($plan['viewports']))return false;
        foreach($plan['viewports'] as $view){
            $device=self::device($view);$receipt=$receipts[self::key($page,$device)]??null;
            if(!is_array($receipt)||($receipt['page']??null)!==$page||($receipt['device']??null)!==$device||
                ($receipt['viewport_digest']??null)!==$plan['digest']||($receipt['status']??null)!=='passed'||!is_string($receipt['captured_at']??null))return false;
            $at=strtotime($receipt['captured_at']);
            if($at===false||$at<$requested||$at>time()+300||$at<time()-MAD4B_SCP_Locale_Experience_Alerts::MAX_AGE)return false;
        }
        return true;
    }

    public static function page_scope(string $page,array $plan): string {
        return hash('sha256',wp_json_encode([$page,$plan['digest']??null]));
    }

    /** Update only the affected scope and viewport; never borrow legacy page-only receipts. */
    public static function record(array $item,string $page,string $device,array $plan,string $scope,string $captured_at,bool $passed): array {
        if(($item['scope_digest']??null)!==$scope){
            $item['observed_pages']=[];$item['observed_contexts']=[];
        }
        $item['scope_digest']=$scope;
        $key=self::key($page,$device);
        $previous=$item['observed_contexts'][$key]??null;
        $prior=is_array($previous)?strtotime($previous['captured_at']??''):false;
        $current=strtotime($captured_at);
        if($current===false||($prior!==false&&($prior>$current||($prior===$current&&($previous['status']??null)==='failed'&&$passed))))return $item;
        if(!$passed)unset($item['observed_pages'][hash('sha256',$page)]);
        $item['observed_contexts'][$key]=['page'=>$page,'device'=>$device,'captured_at'=>$captured_at,
            'viewport_digest'=>$plan['digest'],'status'=>$passed?'passed':'failed'];
        return $item;
    }
}
