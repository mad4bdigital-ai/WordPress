<?php
namespace Commerce\Composition {class RequestAdvancePayments {static function isAdvance($o){return $o instanceof \WC_Order&&$o->get_meta('_request_collection_kind')==='advance';}}}
namespace {
class WC_Order {function __construct(public array $meta,public string $currency='USD'){}function get_meta($k){return $this->meta[$k]??'';}function get_currency(){return $this->currency;}}
function ck($ok,$message){if(!$ok)throw new \RuntimeException($message);echo "PASS $message\n";}
require dirname(__DIR__).'/includes/SingleFluentPaymentRouter.php';
use Commerce\Composition\SingleFluentPaymentRouter as Router;
$meta=['_request_collection_kind'=>'advance','_request_form_id'=>42,'_request_source_id'=>7,'_request_rate_id'=>8,'_request_advance_money'=>['currency'=>'USD']];$ref=['form_id'=>42,'source'=>7,'rate'=>8,'currency'=>'USD','adapter'=>'server_rate_v1'];$order=new WC_Order($meta);
ck(Router::referenceMatchesOrder($order,$ref),'exact receipt reference accepted');
foreach(['form_id'=>6,'source'=>9,'rate'=>10,'currency'=>'EUR'] as $field=>$v){$bad=array_replace($ref,[$field=>$v]);ck(!Router::referenceMatchesOrder($order,$bad),'wrong '.$field.' rejected');}
ck(!Router::referenceMatchesOrder(new WC_Order($meta,'EUR'),$ref),'order currency mismatch');ck(!Router::referenceMatchesOrder(new WC_Order(array_replace($meta,['_request_advance_money'=>['currency'=>'EUR']])),$ref),'saved money currency mismatch');ck(!Router::referenceMatchesOrder(new WC_Order(array_replace($meta,['_request_collection_kind'=>'sale'])),$ref),'unrelated order rejected');
$direct=array_replace($meta,['_request_rate_id'=>0]);ck(Router::referenceMatchesOrder(new WC_Order($direct),array_replace($ref,['rate'=>0,'adapter'=>'server_direct_v1'])),'direct zero rate preserved');
$meta['_mad4b_single_fluent_reference_v1']=array_replace($ref,['source'=>999]);try{Router::validatePayment(new WC_Order($meta));throw new \RuntimeException('validation accepted');}catch(\Exception $e){ck($e->getMessage()==='The payment reference does not match this receipt.','payment validation stops before quote or gateway');}
}
