<?php
/**
 * @version		2.5.4
 * @package		Joomla
 * @subpackage	EShop
 * @author  	Giang Dinh Truong
 * @copyright	Copyright (C) 2012 Ossolution Team
 * @license		GNU/GPL, see LICENSE.php
 */
// no direct access
defined( '_JEXEC' ) or die();
//require dirname(__FILE__) . '/Chinwei6_LinePay.php';

class os_linepay extends os_payment
{
	/**
	 * Constructor functions, init some parameter
	 *
	 * @param object $params
	 */
	public function __construct($params, $config = array())
	{
		parent::__construct($params, $config);
		$this->mode = $params->get('line_mode');
		$this->channelId = $params->get('line_channelid');
		$this->channelSecret = $params->get('line_secret');
		$this->channelId_test = $params->get('line_channelid_test');
		$this->channelSecret_test = $params->get('line_secret_test');
	}

	/**
	 * Process payment 
	 *
	 */
	public function processPayment($data)
	{
	    /*if ($this->mode === '1') {
			$this->url = 'https://api-pay.line.me/v2/payments/';
		} else {
			$this->url = 'https://sandbox-api-pay.line.me/v2/payments/';
		}*/
		if ($this->mode === '1') {
			$this->url = 'https://api-pay.line.me/v2/payments/';
			$channelId     = $this->channelId;  // 通路ID
            $channelSecret = $this->channelSecret;  // 通路密鑰
		} else {
			$this->url = 'https://sandbox-api-pay.line.me/v2/payments/';
			$channelId     = $this->channelId_test;  // 通路ID
            $channelSecret = $this->channelSecret_test;  // 通路密鑰
		}
		require_once("Chinwei6_LinePay.php");
		require_once("Mobile_Detect.php");

          $apiEndpoint   = $this->url;  // API 位置
       //   $channelId     = $this->channelId;  // 通路ID
         // $channelSecret = $this->channelSecret;  // 通路密鑰
        
          // 建立 Chinwei6\LinePay 物件
          $LinePay = new Chinwei6\LinePay($apiEndpoint, $channelId, $channelSecret);
          $app     = JFactory::getApplication();
    	  $db      = JFactory::getDbo();
          $query   = $db->getQuery(true);
          $siteUrl = JUri::base();
    	  $Itemid  = $app->input->getInt('Itemid', 0);
          // 建立訂單資訊作為 POST 的參數
          $params = [
              "productName"     => JText::sprintf('ESHOP_PAYMENT_FOR_ORDER', $data['order_id']),
              "productImageUrl" => "https://isbjorn.com.tw/images/logo_left.png",
              "amount"          => round($data['total']),
              "currency"        => "TWD",
              "confirmUrl" => $siteUrl . 'index.php?option=com_eshop&task=checkout.verifyPayment&payment_method=os_linepay',
              "cancelUrl" => $siteUrl . 'index.php?option=com_eshop&view=checkout&layout=cancel&id=' . $data['order_id'],
              "orderId"         =>  $data['order_id'],
              "confirmUrlType"  => "CLIENT",
          ];
        
          // 發送 reserve 請求，reserve() 回傳的結果為 Associative Array 格式
          $result = $LinePay->reserve($params);
           if($result['returnCode'] == '0000') {
            // Reserve 請求成功!
            $detect = new Mobile_Detect;
 
            if ( $detect->isMobile() ) {
                $paymentUrl = $result['info']['paymentUrl']['app'];
            }
            else {
                $paymentUrl = $result['info']['paymentUrl']['web'];
            }
          }
          $row = JTable::getInstance('Eshop', 'Order');
          $row->load($data['order_id']);
          $row->transaction_id = $result['info']['transactionId'];
          $row->store();
          
          print_r($result);
      
         //  echo '<a href="' .  $paymentUrl . '">點此連至 Line 頁面登入帳戶</a>';
         header('Location: '. $paymentUrl );
	}
	 public function validate()	{
	     require_once("Chinwei6_LinePay.php");
         $session = JFactory::getSession();
         $app     = JFactory::getApplication();
        
         if ($this->mode === '1') {
			$this->url = 'https://api-pay.line.me/v2/payments/';
			$channelId     = $this->channelId;  // 通路ID
            $channelSecret = $this->channelSecret;  // 通路密鑰
		} else {
			$this->url = 'https://sandbox-api-pay.line.me/v2/payments/';
			$channelId     = $this->channelId_test;  // 通路ID
            $channelSecret = $this->channelSecret_test;  // 通路密鑰
		}
        
          $apiEndpoint   = $this->url;  // API 位置
          // 建立 Chinwei6\LinePay 物件
          $LinePay = new Chinwei6\LinePay($apiEndpoint, $channelId, $channelSecret);
          
          // transactionId 來自之前 Reserve API 請求的回應
          $transactionId = (string) $_GET['transactionId'];

        //  $id = $session->get('order_id');
          $row = JTable::getInstance('Eshop', 'Order');
          $db = JFactory::getDbo();
            $query = $db
                ->getQuery(true)
                ->select('id')
                ->from($db->quoteName('#__eshop_orders'))
                ->where($db->quoteName('transaction_id') . " = " . $db->quote($transactionId));
            // Reset the query using our newly populated query object.
           $db->setQuery($query);
           $id = $db->loadResult();
           $row->load($id);
           $orderNo = $row->order_number;
        // 建立 confirm API 所需要的參數
           $params = [
              "amount"   =>  $row->total,
              "currency" => "TWD",
          ];
          // 發送 confirm 請求，confirm() 回傳的結果為 Associative Array 格式
          $result = $LinePay->confirm($transactionId, $params);
          if($result['returnCode'] == '0000') {
            // $row->transaction_id =  $transactionId;
             $row->payment_date = date('Y-m-d');
		    //   $row->order_status_id = EshopHelper::getConfigValue('complete_status_id');
			$row->store();
			EshopHelper::completeOrder($row);
			JPluginHelper::importPlugin('eshop');
			JFactory::getApplication()->triggerEvent('onAfterCompleteOrder', array($row));
			//Send confirmation email here
			if (EshopHelper::getConfigValue('order_alert_mail'))
			{
				EshopHelper::sendEmails($row);
			}
		
			$app->redirect(JRoute::_('index.php?option=com_eshop&view=checkout&layout=complete&order_number='.$orderNo));  
			return true;
          }
          var_dump($result);
	 }
	public function verifyPayment()
	{
	   $ret = $this->validate();
		
	}
}