<?php
/** Company Manager read-only projection of the loaded Original313 service. */
defined('ABSPATH') || exit;
final class MAD4B_Company_Native_Recovery_Discovery_V1 {
    const SOURCE='MAD4B_Original_313_Receipt_Recovery_Finalizer_V1';
    public static function boot():void {
        add_action('wp_abilities_api_init',[__CLASS__,'register_abilities'],85);
    }
    private static function operation():?string {
        $source=self::SOURCE;
        if(!class_exists($source,false)||!is_callable([$source,'status'])||!defined($source.'::OPERATION'))return null;
        $id=constant($source.'::OPERATION');
        return is_string($id)&&preg_match('/^[a-z][a-z0-9.]{2,79}$/D',$id)?$id:null;
    }
    public static function permission():bool {
        return class_exists('MAD4B_Company_Portfolio_Manager_V1',false)
            &&MAD4B_Company_Portfolio_Manager_V1::staging()
            &&is_user_logged_in()
            &&class_exists('MAD4B_SCP_Policy',false)
            &&MAD4B_SCP_Policy::can_read()===true
            &&MAD4B_SCP_Policy::can_admin()===true;
    }
    public static function register_abilities():void {
        if(!function_exists('wp_register_ability')||!class_exists('MAD4B_Company_Portfolio_Manager_V1',false)
            ||!MAD4B_Company_Portfolio_Manager_V1::staging())return;
        foreach([self::descriptor(),self::catalog_descriptor()] as $descriptor){
            if($descriptor===null)continue;
            $ability=$descriptor['name'];
            if(function_exists('wp_has_ability')&&wp_has_ability($ability))continue;
            wp_register_ability($ability,$descriptor['definition']);
        }
    }
    private static function descriptor():?array {
        $id=self::operation();
        if($id===null)return null;
        return ['name'=>'mad4b/'.str_replace('.','-',$id).'-status','definition'=>[
            'label'=>ucwords(str_replace('.',' ',$id)).' Status',
            'description'=>'Company Manager read-only native operation setup discovery from the loaded Original313 provider. Does not issue a job, retry, certify or execute.',
            'category'=>'mad4b-read',
            'permission_callback'=>[__CLASS__,'permission'],
            'execute_callback'=>[__CLASS__,'status'],
            'input_schema'=>['type'=>'object','additionalProperties'=>false,'properties'=>new stdClass()],
            'output_schema'=>['type'=>'object','additionalProperties'=>true],
            'meta'=>['public'=>false,'show_in_rest'=>false,
                'mcp'=>['public'=>false,'type'=>'tool','surface'=>'read'],
                'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]],
        ]];
    }
    private static function catalog_descriptor():?array {
        $core='MAD4B_SCP_Progressive_Operation_Discovery';
        if(!class_exists($core,false)||!is_callable([$core,'native_operation_catalog']))return null;
        $facets=array_values($core::facet_fields());
        $scopes=['native'];foreach(['release','resource'] as $scope){if(is_callable([$core,$scope.'_operation_catalog']))$scopes[]=$scope;}
        return ['name'=>'mad4b/company-native-operation-discover','definition'=>[
            'label'=>'Company Native Operation Discovery',
            'description'=>'Discover native Database Management, Recovery and other operation families from the current first-party catalog. Filter by provider, resource kind, source family and setup state. Read only.',
            'category'=>'mad4b-read','permission_callback'=>[__CLASS__,'permission'],
            'execute_callback'=>[__CLASS__,'discover'],
            'input_schema'=>['type'=>'object','additionalProperties'=>false,'properties'=>[
                'query'=>['type'=>'string','maxLength'=>160],
                'catalog_scope'=>['type'=>'string','enum'=>$scopes],
                'filters'=>['type'=>'object','additionalProperties'=>false,'properties'=>array_fill_keys($facets,['type'=>'string','maxLength'=>160])],
                'group_by'=>['type'=>'string','enum'=>$facets],
                'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>$core::MAX_PAGE_SIZE],
                'offset'=>['type'=>'integer','minimum'=>0]]],
            'output_schema'=>['type'=>'object','additionalProperties'=>true],
            'meta'=>['public'=>false,'show_in_rest'=>false,'mcp'=>['public'=>false,'type'=>'tool','surface'=>'read'],
                'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]]]];
    }
    public static function discover($input=[]){
        if(!self::permission())return new WP_Error('mad4b_recovery_read_denied','Central administrative read permission required',['status'=>403]);
        $descriptor=self::catalog_descriptor();
        if($descriptor===null)return new WP_Error('mad4b_native_catalog_unavailable','Original discovery service unavailable',['status'=>503]);
        $core='MAD4B_SCP_Progressive_Operation_Discovery';
        $facets=$core::facet_fields();
        if(!is_array($input)||array_diff(array_keys($input),['query','filters','group_by','limit','offset','catalog_scope'])
            ||!in_array($input['catalog_scope']??'native',$descriptor['definition']['input_schema']['properties']['catalog_scope']['enum'],true)
            ||!is_string($input['query']??'')||strlen($input['query']??'')>160
            ||!is_array($input['filters']??[])||!is_string($input['group_by']??'')
            ||(($input['group_by']??'')!==''&&!in_array($input['group_by'],$facets,true))
            ||(isset($input['limit'])&&(!is_int($input['limit'])||$input['limit']<1||$input['limit']>$core::MAX_PAGE_SIZE))
            ||(isset($input['offset'])&&(!is_int($input['offset'])||$input['offset']<0)))
            return new WP_Error('mad4b_native_catalog_input_invalid','Invalid discovery parameters',['status'=>422]);
        foreach($input['filters']??[] as $k=>$v)
            if(!in_array($k,$facets,true)||!is_string($v)||strlen($v)>160)
                return new WP_Error('mad4b_native_catalog_filter_invalid','Invalid catalog facet',['status'=>422]);
        $scope=$input['catalog_scope']??'native';
        $catalog=match($scope){'release'=>$core::release_operation_catalog(),'resource'=>$core::resource_operation_catalog(),default=>$core::native_operation_catalog()};
        $result=$core::select($catalog,$input['query']??'',$input['limit']??null,$input['offset']??0,
            $input['filters']??[],$input['group_by']??'');
        return $result+['catalog_scope'=>$scope,'release_source_coverage'=>$catalog['release_source_coverage']??null,
            'resource_source_coverage'=>$catalog['resource_source_coverage']??null,
            'unified_host_review_observed'=>$catalog['unified_host_review_observed']??false,
            'source_state'=>$catalog['state'],'source_observed_at'=>$catalog['observed_at']??null,
            'candidate_state'=>$catalog['candidate_state']??'UNAVAILABLE','candidate_count'=>$catalog['candidate_count']??0,
            'candidate_source_state'=>$catalog['candidate_source_state']??'UNAVAILABLE',
            'registered_count'=>$catalog['registered_count']??0,
            'authorizing'=>false,'execution_ready'=>false,'complete_external_coverage_proven'=>false];
    }
    public static function status($input=[]){
        if(!self::permission())return new WP_Error('mad4b_recovery_read_denied','Central administrative read permission required',['status'=>403]);
        if(!is_array($input)||$input)return new WP_Error('mad4b_recovery_input_invalid','No arguments accepted',['status'=>422]);
        $id=self::operation();$source=self::SOURCE;
        if($id===null)return new WP_Error('mad4b_recovery_source_unavailable','Original recovery service unavailable',['status'=>503]);
        try{$row=$source::status();}catch(Throwable $e){$row=null;}
        $valid=is_array($row)&&($row['operation_id']??null)===$id
            &&($row['contract']??null)===$source::CONTRACT;
        return ['contract'=>'mad4b.company-manager.native-recovery-discovery.v1','operation_id'=>$id,
            'source_contract'=>$source::CONTRACT,'state'=>!$valid?'SOURCE_STATUS_UNAVAILABLE':
              (($row['operational_ready']??null)===true?'SOURCE_SETUP_REPORTED_READY':'SOURCE_SETUP_NOT_READY'),
            'source_setup_observed'=>$valid,'source_setup_ready'=>$valid&&($row['operational_ready']??null)===true,
            'independent_readback_ready'=>$valid&&($row['independent_readback_ready']??null)===true,
            'exact_job_authority_required'=>true,'execution_ready'=>false,
            'original_313_certified'=>false,'authorizing'=>false,'mutation_performed'=>false];
    }
}
