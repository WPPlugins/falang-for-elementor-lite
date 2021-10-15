<?php
/*
Plugin Name: Falang for Elementor Lite
Description: Manage translation for Elementor with Falang
Author: Faboba
Author URI: https://www.faboba.com
Version: 1.2
*/

use Elementor\Controls_Manager;
use Elementor\Core\Schemes;
use Elementor\Controls_Stack;
use Elementor\Element_Base;

Class FalangElementor {

    private static $elements = array(); //list of widgets translatable
	var $default_language; //default language (Falang or QTranslate)
	var $language_list; //list of active language (Falang or QTranslate)

	function __construct() {

		define( 'FALANG_ELEMENTOR_DIR', dirname( __FILE__ ) ); // plugin name as known by WP

		//Falang must be active.
		include_once(ABSPATH.'wp-admin/includes/plugin.php');
		if ( !is_plugin_active( 'falang/falang.php' ) ) {
			return;
		}

		//load all widgets
		add_action('plugins_loaded', array( $this,'init_widgets'));

		add_action('init', array( $this, 'init' ) );
	}

	function init() {
		//init languages
		$this->default_language = $this->get_default_language();
		$this->language_list    = $this->get_languages_list( array( 'hide_default' => true ) );

		//backend
		//after section use for simple item
		add_action( 'elementor/element/after_section_end', array($this,'after_section_end'), 10, 2 );

		//use for repeatable item
		add_action( 'elementor/element/before_section_start', array($this,'before_section_start'), 10, 3 );

		//frontend translation
		add_action( 'elementor/frontend/widget/before_render', array($this,'frontend_widget_before_render'));

	}

	function add_languages_module_tabs( $tabs ) {
		$tabs['falang'] = esc_html__( 'Falang', 'falang-elementor' );
		return $tabs;
	}



	function get_default_language() {
		return Falang()->get_model()->get_default_language();
	}

	function get_languages_list( $args = array() ) {
		return Falang()->get_model()->get_languages_list( $args );
	}



	function init_widgets() {
        $this->loadConfigElements(FALANG_ELEMENTOR_DIR . '/widgets/*.json');
        $this->loadConfigElements(FALANG_ELEMENTOR_DIR . '/widgets/xtemos/*.json');
	}

    private function loadConfigElements($path){
        //load each element supported for translation
        $files = glob($path);

        foreach ( $files as $file ) {
            if(is_file($file)){
                $element = $this->loadJsonFile($file);
                if (isset($element['widget_name'])){
                    static::$elements[$element['widget_name']] = $element;
                }
            }
        }
    }

    /**
     * Loads a bootstrap config.
     *
     * @param string $file
     * @param array  $parameters
     *
     * @return array
     */
    protected function loadJsonFile($file)
    {
        if (!$content = @file_get_contents($file)) {
            throw new RuntimeException("Unable to load file '{$file}'");
        }

        if (!is_array($value = @json_decode($content, true))) {
            throw new RuntimeException("Invalid JSON format in '{$file}'");
        }

        return $value;
		}

    public function getElements(){
        return static::$elements;
    }

    /**
     * @param $name
     * @param $language
     *
     * @return string
     */
    private function getTranslatedFieldName($name, $language)
    {
        return $name . '_' . strtolower($language->locale);
	}

	/*
	 * backend method use to add translated field after the original section
	 * */
	function after_section_end($section, $section_id){
		$widget_name = $section->get_name();
        $elts = $this->getElements();

		if (!isset($elts[$widget_name]['section_name'])){return;}
		//can start with 'section_' due to extra widget like xtempos
		$section_name = $elts[$widget_name]['section_name'];

		if ( $section_name === $section_id ) {

			//try override only on supported module
			//module are all in lowercase
			if (!array_key_exists($widget_name,$elts)){return;}

			$section_label =  $section->get_controls($section_name);

			#Start Custom Settings Section
			foreach ($this->language_list as $language){
				$language_slug = sanitize_key( '_' . $language->locale );
				$flag = $language->get_flag();
				$section_name_locale = $section_name.'<span>'.$flag.'</span>';

				//single item



				//add simple item (need to add a section)
				if (isset($elts[$widget_name]['control']) && !empty($elts[$widget_name]['control'])){

					//add section
					$section->start_controls_section(
						$section_name_locale,
						[
							//'label' => __( $section_label['label'].' '.$language->locale, 'falang' ),
							'label' => '<span>'.$flag.'</span>',
							'tab' => $section_label['tab'],
						]
					);

					foreach ($elts[$widget_name]['control'] as $key){
						$control = $section->get_controls($key);
						$control_title = $control['name'].$language_slug;
						$section->add_control(
							$control_title,
							[
								'label' => __( $control['label'].' '.$language->locale, 'falang-elementor' ),
								'type' => $control['type'],
								'placeholder' => isset($control['placeholder'])?$control['placeholder']:'',
								'label_block' =>  isset($control['label_block'])?$control['label_block']:true,
							]
						);
					}

					#End Custom Settings Section
					$section->end_controls_section();
				}

				//add repeatable item no section added all are aded in sub item.
				if (isset($elts[$widget_name]['repeatable'])&& !empty($elts[$widget_name]['repeatable'])) {
					$repeatable_name = array_keys($elts[$widget_name]['repeatable'][0])[0];

    				// Get existing control
					//$control = \Elementor\Plugin::instance()->controls_manager->get_control_from_stack( $section->get_unique_name(), 'icon_list' );
					$control = $section->get_controls($repeatable_name);

					if ( is_wp_error( $control ) ) {
						return;
					}

					foreach ($elts[$widget_name]['repeatable'][0][$repeatable_name] as $key) {
						//construct elt to add
						$elt =
							[
								'name' => $control['fields'][$key]['name'].$language_slug,
								'label' => $control['fields'][$key]['label'].'&nbsp;<span>'.$flag.'</span>',
								'type' => $control['fields'][$key]['type'],
								'placeholder' => isset($control['fields'][$key]['placeholder'])?$control['fields'][$key]['placeholder']:'',
								'label_block' => isset($control['fields'][$key]['label_block'])?$control['fields'][$key]['label_block']:true,
							];
						$control['fields'][$this->getTranslatedFieldName($key,$language)] = $elt;
					}

					$section->update_control($repeatable_name,$control );

				}//end repeatable
				//add


			}//end languages
		}
	}

	function before_section_start($element, $section_id, $args){

//		if ( $section_name === $section_id ) {
//
//		}
		if ( 'section' === $element->get_name() && 'section_background' === $section_id ) {
//			if (isset(self::$widgets[$widget_name]['repeatable'])) {
//
//			}
		}
	}

	function frontend_widget_before_render( \Elementor\Element_Base $element){
		$widget_name = $element->get_name();
        $elts = $this->getElements();

		//try override only on supported module
		//module are all in lowercase
		if (array_key_exists($widget_name,$elts)){
			$current_language = Falang()->get_current_language();
			//manage sinple widget
			if (isset($elts[$widget_name]['control']) && !empty($elts[$widget_name]['control'])) {
				if ( $current_language->locale != $this->get_default_language()->locale ) {
					foreach ( $elts[ $widget_name ]['control'] as $key ) {
						$settings_key = $this->getTranslatedFieldName($key,$current_language);
						if ( $element->get_settings( $settings_key ) ) {
							$element->set_settings( $key, $element->get_settings( $settings_key ) );
						}
					}
				}
			}

			//manage repeatable item
			if (isset($elts[$widget_name]['repeatable']) && !empty($elts[$widget_name]['repeatable'])) {
                $repeatable_name = array_keys($elts[$widget_name]['repeatable'][0])[0];
				$repeatable = $element->get_settings($repeatable_name);

				foreach ($elts[$widget_name]['repeatable'][0][$repeatable_name] as $key) {
					foreach ($repeatable as $index => $repeat){
						$settings_key = $this->getTranslatedFieldName($key,$current_language);
						if ( isset($repeat[$settings_key]) && !empty($repeat[$settings_key]) ) {
							$repeatable[$index][$key] = $repeat[$settings_key];
						}
					}
				}
				//override repeatable item with translation
				$element->set_settings( $repeatable_name, $repeatable );
			}

		}
	}

}

$FalangElementor = new FalangElementor();