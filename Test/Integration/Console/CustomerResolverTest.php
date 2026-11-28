<?php

declare(strict_types=1);

namespace Yireo\CustomerCommands\Test\Integration\Console;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Test\Fixture\Customer;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Test\Fixture\Group;
use Magento\Store\Test\Fixture\Store;
use Magento\Store\Test\Fixture\Website;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Yireo\CustomerCommands\Console\CustomerResolver;

final class CustomerResolverTest extends TestCase
{
    #[Config('customer/account_share/scope', '0', ScopeInterface::SCOPE_STORE, 'default')]
    #[DataFixture(Website::class, as: 'website2')]
    #[DataFixture(Customer::class, as: 'customer')]
    public function testIgnoresWebsiteOfCustomerInGlobalScope(): void
    {
        $customer = $this->getFixture('customer');
        $websiteCode = (string)$this->getFixture('website2')->getCode();

        $resolvedByEmail = $this->resolve([
            '--customer_email' => $customer->getEmail(),
            '--website' => $websiteCode,
        ]);
        $resolvedById = $this->resolve([
            '--customer_id' => (string)$customer->getId(),
            '--website' => $websiteCode,
        ]);

        $this->assertSame((int)$customer->getId(), (int)$resolvedByEmail->getId());
        $this->assertSame((int)$customer->getId(), (int)$resolvedById->getId());
    }

    #[Config('customer/account_share/scope', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[DataFixture(Website::class, as: 'website2')]
    #[DataFixture(Customer::class, as: 'customer')]
    public function testRejectsCustomerIdOfOtherWebsiteInWebsiteScope(): void
    {
        $customer = $this->getFixture('customer');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Unable to load customer');

        $this->resolve([
            '--customer_id' => (string)$customer->getId(),
            '--website' => (string)$this->getFixture('website2')->getCode(),
        ]);
    }

    #[DbIsolation(false)]
    #[Config('customer/account_share/scope', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[DataFixture(Website::class, as: 'website2')]
    #[DataFixture(Group::class, ['website_id' => '$website2.id$'], 'group2')]
    #[DataFixture(Store::class, ['store_group_id' => '$group2.id$'], 'store2')]
    #[DataFixture(Customer::class, ['website_id' => '$website2.id$', 'store_id' => '$store2.id$'], 'customer')]
    public function testFindsCustomerOfSecondWebsiteByEmailOnlyWithWebsite(): void
    {
        $customer = $this->getFixture('customer');

        $resolved = $this->resolve([
            '--customer_email' => $customer->getEmail(),
            '--website' => (string)$this->getFixture('website2')->getCode(),
        ]);
        $this->assertSame((int)$customer->getId(), (int)$resolved->getId());

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Unable to load customer');
        $this->resolve(['--customer_email' => $customer->getEmail()]);
    }

    #[DataFixture(Customer::class, as: 'customer')]
    public function testTrimsCustomerEmailAndId(): void
    {
        $customer = $this->getFixture('customer');

        $resolvedByEmail = $this->resolve(['--customer_email' => ' ' . $customer->getEmail() . ' ']);
        $resolvedById = $this->resolve(['--customer_id' => ' ' . $customer->getId() . ' ']);

        $this->assertSame((int)$customer->getId(), (int)$resolvedByEmail->getId());
        $this->assertSame((int)$customer->getId(), (int)$resolvedById->getId());
    }

    /**
     * @param array<string, string> $parameters
     */
    private function resolve(array $parameters): CustomerInterface
    {
        $resolver = Bootstrap::getObjectManager()->create(CustomerResolver::class);
        $command = new Command('test');
        $resolver->addOptions($command);

        return $resolver->resolve(
            new ArrayInput($parameters, new InputDefinition($command->getDefinition()->getOptions()))
        );
    }

    private function getFixture(string $name): DataObject
    {
        return DataFixtureStorageManager::getStorage()->get($name);
    }
}
