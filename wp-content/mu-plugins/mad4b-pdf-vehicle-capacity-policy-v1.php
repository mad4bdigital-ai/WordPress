<?php
/**
 * Plugin Name: MAD4B PDF Vehicle Capacity Policy 2026
 * Description: Source-backed conservative planning caps for PDF 2026 road vehicle categories; commercial supplier/fleet approval stays separate.
 * Version: 1.0.1
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_PDF_Vehicle_Capacity_Policy_V1',false)) {
final class MAD4B_PDF_Vehicle_Capacity_Policy_V1 {
    public const CONTRACT='mad4b.pdf-2026-vehicle-capacity-planning.v1';
    public const REVISION='2026-11-22-evidence-1';
    public static function sourceCatalog():array {
        // The PDF itself specifies vehicle CATEGORY, not a specific fleet asset.
        // These intentionally reduced capacities are operator planning limits,
        // not manufacturer ratings or a claim that the supplier owns a vehicle.
        // Distinguish published seat counts (sometimes INCLUDE driver) from passenger seats.
        return [
            'limousine'=>[
                'label'=>'Chauffeured sedan / limousine','max_passengers'=>3,'max_large_bags'=>2,
                'basis'=>'Egyptian private-transfer examples: 3 passengers, 2 large cases',
                'evidence_urls'=>['https://sunriseegypttours.com/transfers/','https://travelsofegypt.com/transfers'],
                'model_variant_verified'=>false
            ],
            'luxury_7_seats'=>[
                'label'=>'Luxury 7-seat category (variant unspecified)','max_passengers'=>5,'max_large_bags'=>3,
                'basis'=>'Conservative planning deduction below seven labeled total seats; actual driver seats and luggage compartment unknown',
                'evidence_urls'=>[
                    'https://hyundai-egypt.net/wp-content/uploads/2025/01/Staria_Brochure.pdf',
                    'https://www.hyundai.com/worldwide/en/newsroom/detail/0000000538'
                ],
                'model_variant_verified'=>false
            ],
            'h1'=>[
                'label'=>'Hyundai H1 / family van','max_passengers'=>6,'max_large_bags'=>5,
                'basis'=>'Conservative below Egypt operator 7 passengers / 6 bags; each actual H1 configuration needs evidence',
                'evidence_urls'=>['https://www.cairoairportbus.com/en/fleet','https://future-transfer.com/en/fleet'],
                'model_variant_verified'=>false
            ],
            'hiace'=>[
                'label'=>'Toyota Hiace / tourist minibus','max_passengers'=>7,'max_large_bags'=>6,
                'basis'=>'Tour operator cites 7 passengers / 7 large cases; Toyota Egypt markets multiple configurations incl VIP 6 and commuter 15',
                'evidence_urls'=>[
                    'https://sunriseegypttours.com/transfers/',
                    'https://toyota.com.eg/en/finance/select/toyota-hiace?is_new=true&model=11'
                ],
                'model_variant_verified'=>false
            ],
            'coaster'=>[
                'label'=>'Toyota Coaster / mid-size coach','max_passengers'=>18,'max_large_bags'=>12,
                'basis'=>'Toyota KSA 20 total seats INCLUDING driver for specified 2026 variant: 19 passenger seats; reserve additional margin. Suitcases are conservative operator planning estimate, not OEM spec.',
                'evidence_urls'=>[
                    'https://www.toyota.com.sa/en/vehicles/coaster/full-specs',
                    'https://future-transfer.com/en/fleet'
                ],
                'model_variant_verified'=>false
            ],
            'bus'=>[
                'label'=>'Tourist coach / unspecified bus model','max_passengers'=>30,'max_large_bags'=>24,
                'basis'=>'Egypt operator cites 33-seat touring coach; smaller internal working maximum to reserve space for staff/luggage. Supplier vehicle must be identified.',
                'evidence_urls'=>[
                    'https://sunriseegypttours.com/transfers/',
                    'https://alradwantravel-eg.com/en/company-fleet/'
                ],
                'model_variant_verified'=>false
            ],
        ];
    }
    public static function childSafety():array {
        return [
            'policy'=>'internal_child_resraint_safety_policy',
            'approval_scope'=>'planning_and_request_validation_only',
            'all_children_and_infants_need_own_seat'=>true,
            'lap_infants_allowed'=>false,
            'rear_facing_under_15_months'=>true,
            'rear_facing_until_seat_height_weight_limits'=>true,
            'booster_by_fit_age_height_weight'=>true,
            'rear_seat_preferred_for_children_under_13'=>true,
            'age_height_weight_required_for_actual_seat_selection'=>true,
            'vehicle_seatbelt_and_anchor_compatibility_verified'=>false,
            'installed_child_seats_verified'=>false,
            'per_vehicle_child_seat_inventory_verified'=>false,
            'do_not_interpret_as_egyptian_statutory_rule'=>true,
            'source_urls'=>[
                'https://www.nhtsa.gov/campaign/right-seat',
                'https://www.nhtsa.gov/car-seats-and-booster-seats/how-install-rear-facing-car-seats',
                'https://unece.org/transportvehicle-regulations/working-party-passive-safety-introduction'
            ]
        ];
    }
    public static function policy():array {
        $c=self::sourceCatalog();
        $s=self::childSafety();
        return [
            'contract'=>self::CONTRACT,'revision'=>self::REVISION,
            'approved_scope'=>'internal_capacity_and_luggage_preplanning',
            'approved_on'=>'2026-11-22',
            'source_document'=>'Transportation 2026 - Sheet1 (2).pdf',
            'source_document_sha256'=>'c3bde2be4ac89f1b7b9671720b552d39646c93ea9fa5a786fe2a9bde8f1644cd',
            'confirmed_supplier_fleet_vehicles'=>0,
            'supplier_seats_verified'=>false,'supplier_luggage_verified'=>false,
            'commercial_sale_approved'=>false,
            'available_inventory_confirmed'=>false,'pricing_authorized'=>false,
            'price_or_rate_written'=>false,
            'baggage_count_from_form6'=>false,
            'driver_seat_included_in_passenger_limit'=>false,
            'categories'=>$c,'child_safety'=>$s,
            'fingerprint'=>hash('sha256',wp_json_encode([$c,$s,self::REVISION]))
        ];
    }
    public static function plan(string $vehicle,array $party,?int $largeBags=null):array|WP_Error {
        $counts=$party['counts']??null;
        if(!is_array($counts)||!in_array($party['status']??'',
            ['verified_original_form6_request','verified_woocommerce_order_backed_by_form6'],true))
            return new WP_Error('vehicle_party_original_request_unverified');
        return self::size($vehicle,$counts,$largeBags,true);
    }
    /** Explicit generation scenario, never a verified customer request. */
    public static function scenario(string $vehicle,array $counts,?int $largeBags=null):array|WP_Error {
        return self::size($vehicle,$counts,$largeBags,false);
    }
    private static function size(string $vehicle,array $counts,?int $largeBags,bool $verified):array|WP_Error {
        $profile=self::sourceCatalog()[$vehicle]??null;
        if(!is_array($profile))return new WP_Error('vehicle_category_unrecognized');
        foreach(['adults','children','infants','total'] as $k) {
            if(!is_int($counts[$k]??null))return new WP_Error('vehicle_party_counts_invalid');
        }
        $n=0;foreach(['adults','children','infants'] as $k){if($counts[$k]<0||$counts[$k]>PHP_INT_MAX-$n)return new WP_Error('vehicle_party_counts_invalid');$n+=$counts[$k];}
        if($n!==$counts['total']||$n<1||$counts['adults']<1||
          $counts['children']<0||$counts['infants']<0)
          return new WP_Error('vehicle_party_counts_invalid');
        if($largeBags!==null&&$largeBags<0)
          return new WP_Error('vehicle_luggage_invalid');
        $minimumPeople=(int)ceil($n/$profile['max_passengers']);
        $minimumBags=$largeBags===null?null:(int)ceil($largeBags/$profile['max_large_bags']);
        $minimum=$minimumBags===null?$minimumPeople:max($minimumPeople,$minimumBags);
        $hasMinors=$counts['children']+$counts['infants']>0;
        return [
            'contract'=>self::CONTRACT,
            'vehicle_key'=>$vehicle,'vehicle_label'=>$profile['label'],
            'verified_party_total'=>$verified?$n:null,'party_total'=>$n,'party_basis'=>$verified?'verified_original_request':'explicit_planning_scenario',
            'passenger_capacity_planning_limit'=>$profile['max_passengers'],
            'large_bags_planning_limit'=>$profile['max_large_bags'],
            'large_bags_requested'=>$largeBags,
            'luggage_input_status'=>$largeBags===null?'missing_not_assumed_zero':'operator_estimate_not_verified_submission',
            'minimum_vehicles_by_passengers'=>$minimumPeople,
            'minimum_vehicles_by_luggage'=>$minimumBags,
            'vehicles_planning_estimate'=>$minimum,
            'requires_child_restraint_review'=>$hasMinors,
            'child_count'=>$counts['children'],'infant_count'=>$counts['infants'],
            'child_seat_installation_and_inventory_verified'=>false,
            'required_child_and_infant_seats'=>$counts['children']+$counts['infants'],
            'all_infants_require_individual_seat'=>true,
            'status'=>'planning_estimate_awaiting_actual_fleet_and_supplier_availability',
            'commercially_bookable'=>false,'commercial_quantity_authorized'=>false,
            'exact_vehicle_count_authorized'=>false,
            'native_transport_rate_not_modified'=>true,
            'evidence_urls'=>$profile['evidence_urls']
        ];
    }
    public static function fromVerifiedRequest(array $party,?int $bags=null):array {
        if(!in_array($party['status']??'',
            ['verified_original_form6_request','verified_woocommerce_order_backed_by_form6'],true))
            return ['status'=>'request_not_verified','vehicles'=>[],
              'policy_scope'=>'internal_planning_only','commercial_approved'=>false];
        $out=[];
        foreach(array_keys(self::sourceCatalog()) as $key) {
            $p=self::plan($key,$party,$bags);
            if(!is_wp_error($p))$out[]=$p;
        }
        return [
            'status'=>'approved_for_internal_planning_only',
            'vehicles'=>$out,'vehicle_type_count'=>count($out),
            'policy_scope'=>'internal_capacity_and_luggage_preplanning',
            'approved_for_booking'=>false,'requires_fleet_supplier_verification'=>true,
            'baggage_count_verified_from_form6'=>false,'policy_revision'=>self::REVISION
        ];
    }
}
}

