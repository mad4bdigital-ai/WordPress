<?php
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Brand_Pattern_Image_Tag',false)) {
    class MAD4B_Brand_Pattern_Image_Tag extends \Elementor\Core\DynamicTags\Data_Tag {
        public function get_name(){return 'mad4b-brand-pattern-image';}
        public function get_title(){return 'MAD4B · Brand Pattern / Shape';}
        public function get_group(){return 'mad4b-brand-patterns';}
        public function get_categories(){return [\Elementor\Modules\DynamicTags\Module::IMAGE_CATEGORY];}
        protected function register_controls(){
            $opts=[''=>'Choose artwork'];
            foreach(MAD4B_Brand_Pattern_Library::rows() as $key=>$row){
                $opts[$key]=($row['kind']==='shape'?'Shape':'Pattern').' · '.$row['title'];
            }
            $this->add_control('pattern_key',[
                'label'=>'Brand Core artwork',
                'type'=>\Elementor\Controls_Manager::SELECT,
                'options'=>$opts
            ]);
        }
        public function get_value(array $options=[]){
            return MAD4B_Brand_Pattern_Library::image((string)$this->get_settings('pattern_key'));
        }
    }
}
