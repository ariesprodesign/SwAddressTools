<?php declare(strict_types=1);

namespace SwAddressTools\Subscriber;

use Shopware\Storefront\Page\Address\AddressPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\Checkout\Payment\PaymentMethodCollection;
use Psr\Log\LoggerInterface;

class AddressToolsSubscriber implements EventSubscriberInterface
{
    private LoggerInterface $logger;

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // AddressPageLoadedEvent::class => 'onAddressPage',
            CheckoutConfirmPageLoadedEvent::class => 'onCheckoutPage',
        ];
    }

    public function onAddressPage(AddressPageLoadedEvent $event): void
    {
        $customer = $event->getSalesChannelContext()->getCustomer();
        if (!$customer) {
            return;
        }

        $shipping = \count($customer->getAddresses()->filterByType('shipping'));
        $billing  = \count($customer->getAddresses()->filterByType('billing'));

        $event->getPage()->addExtension('addressCount', new ArrayStruct([
            'shipping' => $shipping,
            'billing'  => $billing,
            'isGuest'  => false
        ]));
    }

    public function onCheckoutPage(CheckoutConfirmPageLoadedEvent $event): void
    {
        $page = $event->getPage();
        $salesContext = $event->getSalesChannelContext();
        $customer = $salesContext->getCustomer();

        if ($customer) {
            $billingAddress = $customer->getActiveBillingAddress();
        } else {
            $billingAddress = $page->getBillingAddress();
        }

        if (!$billingAddress) {
            return;
        }

        $isBusiness = !empty($billingAddress->getCompany());

        /*$country = $billingAddress->getCountry();

        $this->logger->error('Country', [
            'total' => $country,
        ]);*/

        $cartTotal = $page->getCart()->getPrice()->getTotalPrice();

        $methods = $page->getPaymentMethods();
        $page = $event->getPage();

        $filtered = $methods->filter(function ($method) use ($cartTotal, $isBusiness) {
            $handlerLastschriftPrivate = 'UnzerPayment6\Components\PaymentHandler\UnzerPaylaterDirectDebitSecuredPaymentHandler';
            $handlerLastschriftBusiness = 'UnzerPayment6\Components\PaymentHandler\UnzerDirectDebitSecuredPaymentHandler';
            $handlerInvoice             = 'UnzerPayment6\Components\PaymentHandler\UnzerPaylaterInvoicePaymentHandler';
            $handler = $method->getHandlerIdentifier();

            if ($handler === $handlerLastschriftBusiness) {
                return !$isBusiness;
            }

            if ($handler === $handlerLastschriftPrivate) {
                return $cartTotal <= 3500;
            }

            if ($handler === $handlerInvoice) {
                if ($isBusiness) {
                    return $cartTotal <= 10000;
                }

                return $cartTotal <= 3500;
            }

            return true;
        });

        $page->setPaymentMethods(new PaymentMethodCollection($filtered));
    }
}
