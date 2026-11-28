<?php

declare(strict_types=1);

namespace Yireo\CustomerCommands\Test\Integration\Console\Command;

use Magento\Customer\Test\Fixture\Customer;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory as RegionCollectionFactory;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Yireo\CustomerCommands\Console\Command\AddAddressCommand;

final class AddAddressCommandTest extends TestCase
{
    use CustomerAddressTrait;

    #[DataFixture(Customer::class, as: 'customer')]
    public function testAddsAddressWithRegionName(): void
    {
        $customer = $this->getFixtureCustomer();

        $commandTester = $this->runCommand(AddAddressCommand::class, [
            '--customer_email' => $customer->getEmail(),
            '--firstname' => 'Jane',
            '--lastname' => 'Doe',
            '--street' => '1 Congress Avenue',
            '--city' => 'Austin',
            '--postcode' => '78701',
            '--region' => 'Texas',
            '--country' => 'US',
            '--telephone' => '0123456789',
            '--company' => 'Yireo',
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());

        $addresses = $this->getAddresses((int)$customer->getId());
        $this->assertCount(1, $addresses);

        $address = $addresses[0];
        $this->assertStringContainsString(
            sprintf('Successfully added address (ID: %d) to customer %s', $address->getId(), $customer->getEmail()),
            $commandTester->getDisplay()
        );
        $this->assertSame(['1 Congress Avenue'], $address->getStreet());
        $this->assertSame('Austin', $address->getCity());
        $this->assertSame('78701', $address->getPostcode());
        $this->assertSame('US', $address->getCountryId());
        $this->assertSame('Yireo', $address->getCompany());
        $this->assertSame('TX', $address->getRegion()->getRegionCode());
    }

    #[DataFixture(Customer::class, as: 'customer')]
    public function testAddsAddressWithoutRegionByCustomerId(): void
    {
        $customer = $this->getFixtureCustomer();

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_id' => (string)$customer->getId(),
        ]));

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());

        $addresses = $this->getAddresses((int)$customer->getId());
        $this->assertCount(1, $addresses);
        $this->assertSame('NL', $addresses[0]->getCountryId());
        $this->assertEmpty($addresses[0]->getRegionId());
    }

    #[DataFixture(Customer::class, ['addresses' => [[]]], 'customer')]
    public function testDoesNotChangeDefaultAddressesWithoutFlags(): void
    {
        $customer = $this->getFixtureCustomer();
        $defaultBilling = $customer->getDefaultBilling();
        $defaultShipping = $customer->getDefaultShipping();
        $this->assertNotEmpty($defaultBilling);

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_id' => (string)$customer->getId(),
        ]));
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());

        $customer = $this->reloadCustomer((int)$customer->getId());
        $this->assertCount(2, $this->getAddresses((int)$customer->getId()));
        $this->assertSame($defaultBilling, $customer->getDefaultBilling());
        $this->assertSame($defaultShipping, $customer->getDefaultShipping());
    }

    #[DataFixture(Customer::class, ['addresses' => [[]]], 'customer')]
    public function testSetsDefaultAddressesWithFlags(): void
    {
        $customer = $this->getFixtureCustomer();
        $oldDefaultBilling = $customer->getDefaultBilling();

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_id' => (string)$customer->getId(),
            '--default-billing' => null,
            '--default-shipping' => null,
        ]));
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());

        $newAddress = null;
        foreach ($this->getAddresses((int)$customer->getId()) as $address) {
            if ($address->getCountryId() === 'NL') {
                $newAddress = $address;
            }
        }
        $this->assertNotNull($newAddress);

        $customer = $this->reloadCustomer((int)$customer->getId());
        $this->assertNotSame($oldDefaultBilling, $customer->getDefaultBilling());
        $this->assertSame((string)$newAddress->getId(), (string)$customer->getDefaultBilling());
        $this->assertSame((string)$newAddress->getId(), (string)$customer->getDefaultShipping());
    }

    #[DataFixture(Customer::class, as: 'customer')]
    public function testFailsForInvalidAddress(): void
    {
        $customer = $this->getFixtureCustomer();

        $commandTester = $this->runCommand(AddAddressCommand::class, [
            '--customer_id' => (string)$customer->getId(),
            '--firstname' => 'Jane',
        ]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Error saving address:', $commandTester->getDisplay());
        $this->assertCount(0, $this->getAddresses((int)$customer->getId()));
    }

    #[DataFixture(Customer::class, as: 'customer')]
    public function testRejectsRegionIdOfOtherCountry(): void
    {
        $customer = $this->getFixtureCustomer();
        $texasRegionId = (int)Bootstrap::getObjectManager()->create(RegionCollectionFactory::class)->create()
            ->addFieldToFilter('country_id', ['eq' => 'US'])
            ->addFieldToFilter('code', ['eq' => 'TX'])
            ->getFirstItem()->getId();
        $this->assertGreaterThan(0, $texasRegionId);

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_id' => (string)$customer->getId(),
            '--country' => 'DE',
            '--region' => (string)$texasRegionId,
        ]));

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString(
            sprintf('Region ID %d does not exist for country DE', $texasRegionId),
            $commandTester->getDisplay()
        );
        $this->assertCount(0, $this->getAddresses((int)$customer->getId()));
    }

    #[DataFixture(Customer::class, as: 'customer')]
    public function testRejectsUnknownRegionNameForCountryWithRegions(): void
    {
        $customer = $this->getFixtureCustomer();

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_id' => (string)$customer->getId(),
            '--country' => 'US',
            '--region' => 'Atlantis',
        ]));

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Unknown region "Atlantis" for country US', $commandTester->getDisplay());
        $this->assertCount(0, $this->getAddresses((int)$customer->getId()));
    }

    #[DataFixture(Customer::class, as: 'customer')]
    public function testKeepsRegionNameAsTextForCountryWithoutRegions(): void
    {
        $customer = $this->getFixtureCustomer();

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_id' => (string)$customer->getId(),
            '--region' => 'Utrecht',
        ]));

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $addresses = $this->getAddresses((int)$customer->getId());
        $this->assertCount(1, $addresses);
        $this->assertSame('Utrecht', $addresses[0]->getRegion()->getRegion());
        $this->assertEmpty($addresses[0]->getRegionId());
    }

    #[DataFixture(Customer::class, as: 'customer')]
    public function testRejectsInvalidCountryId(): void
    {
        $customer = $this->getFixtureCustomer();

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_id' => (string)$customer->getId(),
            '--country' => 'Netherlands',
        ]));

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Invalid country ID', $commandTester->getDisplay());
        $this->assertCount(0, $this->getAddresses((int)$customer->getId()));
    }

    #[DataFixture(Customer::class, as: 'customer')]
    public function testAddsAddressByEmailInWebsite(): void
    {
        $customer = $this->getFixtureCustomer();

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_email' => $customer->getEmail(),
            '--website' => 'base',
        ]));

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertCount(1, $this->getAddresses((int)$customer->getId()));
    }

    #[DataFixture(Customer::class, as: 'customer')]
    public function testAddsAddressWithRegionId(): void
    {
        $customer = $this->getFixtureCustomer();

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_id' => (string)$customer->getId(),
            '--country' => 'US',
            '--region' => (string)$this->getTexasRegionId(),
        ]));

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $addresses = $this->getAddresses((int)$customer->getId());
        $this->assertCount(1, $addresses);
        $this->assertSame($this->getTexasRegionId(), (int)$addresses[0]->getRegionId());
    }

    #[DataFixture(Customer::class, as: 'customer')]
    public function testAddsAddressWithRegionCode(): void
    {
        $customer = $this->getFixtureCustomer();

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_id' => (string)$customer->getId(),
            '--country' => 'US',
            '--region' => 'tx',
        ]));

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $addresses = $this->getAddresses((int)$customer->getId());
        $this->assertCount(1, $addresses);
        $this->assertSame('TX', $addresses[0]->getRegion()->getRegionCode());
    }

    #[DataFixture(Customer::class, as: 'customer')]
    public function testAddsAddressWithTrimmedCustomerEmail(): void
    {
        $customer = $this->getFixtureCustomer();

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_email' => ' ' . $customer->getEmail() . ' ',
        ]));

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertCount(1, $this->getAddresses((int)$customer->getId()));
    }

    #[DataFixture(Customer::class, ['addresses' => [[]]], 'customer')]
    public function testSetsOnlyDefaultBillingWithFlag(): void
    {
        $customer = $this->getFixtureCustomer();
        $oldDefaultShipping = (string)$customer->getDefaultShipping();
        $this->assertNotEmpty($oldDefaultShipping);

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_id' => (string)$customer->getId(),
            '--default-billing' => true,
        ]));
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());

        $newAddressId = $this->getNewAddressId($commandTester->getDisplay());
        $customer = $this->reloadCustomer((int)$customer->getId());
        $this->assertSame((string)$newAddressId, (string)$customer->getDefaultBilling());
        $this->assertSame($oldDefaultShipping, (string)$customer->getDefaultShipping());
    }

    #[Config('general/country/allow', 'NL', ScopeInterface::SCOPE_STORE, 'default')]
    #[DataFixture(Customer::class, as: 'customer')]
    public function testFailsForCountryThatIsNotAllowed(): void
    {
        $customer = $this->getFixtureCustomer();

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_id' => (string)$customer->getId(),
            '--country' => 'DE',
        ]));

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Error saving address:', $commandTester->getDisplay());
        $this->assertCount(0, $this->getAddresses((int)$customer->getId()));
    }

    #[DbIsolation(false)]
    #[DataFixture(Customer::class, as: 'customer')]
    public function testUpdatesCustomerGridWithDefaultBillingAddress(): void
    {
        $customer = $this->getFixtureCustomer();
        $this->reindexCustomerGrid();

        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_id' => (string)$customer->getId(),
            '--default-billing' => true,
        ]));

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $gridRow = $this->getCustomerGridRow((int)$customer->getId());
        $this->assertSame('Utrecht', $gridRow['billing_city']);
        $this->assertSame('3511 AA', $gridRow['billing_postcode']);
    }

    public function testFailsForUnknownCustomer(): void
    {
        $commandTester = $this->runCommand(AddAddressCommand::class, $this->getDutchAddressInput([
            '--customer_email' => 'unknown-' . uniqid() . '@example.com',
        ]));

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Unable to load customer', $commandTester->getDisplay());
    }

    private function getTexasRegionId(): int
    {
        return (int)Bootstrap::getObjectManager()->create(RegionCollectionFactory::class)->create()
            ->addFieldToFilter('country_id', ['eq' => 'US'])
            ->addFieldToFilter('code', ['eq' => 'TX'])
            ->getFirstItem()->getId();
    }

    private function getNewAddressId(string $display): int
    {
        $this->assertSame(
            1,
            preg_match('/Successfully added address \(ID: (\d+)\)/', $display, $match),
            $display
        );

        return (int)($match[1] ?? 0);
    }

    /**
     * @param array<string, string|bool|null> $input
     * @return array<string, string|bool|null>
     */
    private function getDutchAddressInput(array $input): array
    {
        return array_merge([
            '--firstname' => 'Jan',
            '--lastname' => 'Jansen',
            '--street' => 'Dorpsstraat 5',
            '--city' => 'Utrecht',
            '--postcode' => '3511 AA',
            '--country' => 'NL',
            '--telephone' => '0301234567',
        ], $input);
    }
}
