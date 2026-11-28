<?php

declare(strict_types=1);

namespace Yireo\CustomerCommands\Test\Integration\Console\Command;

use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\AddressRegistry;
use Magento\Customer\Model\Customer;
use Magento\Customer\Model\CustomerRegistry;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use Symfony\Component\Console\Tester\CommandTester;

trait CustomerAddressTrait
{
    /**
     * @param class-string $commandClass
     * @param array<string, mixed> $input
     * @param list<string> $answers
     */
    private function runCommand(string $commandClass, array $input, array $answers = []): CommandTester
    {
        $command = Bootstrap::getObjectManager()->create($commandClass);
        $commandTester = new CommandTester($command);
        $commandTester->setInputs($answers);
        $commandTester->execute($input, ['interactive' => $answers !== []]);

        return $commandTester;
    }

    private function getFixtureCustomer(string $name = 'customer'): CustomerInterface
    {
        $customerId = (int)DataFixtureStorageManager::getStorage()->get($name)->getId();

        return $this->reloadCustomer($customerId);
    }

    private function reloadCustomer(int $customerId): CustomerInterface
    {
        Bootstrap::getObjectManager()->get(CustomerRegistry::class)->remove($customerId);

        return $this->getCustomerRepository()->getById($customerId);
    }

    /**
     * @return AddressInterface[]
     */
    private function getAddresses(int $customerId): array
    {
        $searchCriteriaBuilder = Bootstrap::getObjectManager()->create(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->addFilter('parent_id', $customerId);

        return array_values($this->getAddressRepository()->getList($searchCriteriaBuilder->create())->getItems());
    }

    private function addressExists(int $addressId): bool
    {
        Bootstrap::getObjectManager()->get(AddressRegistry::class)->remove($addressId);

        try {
            $this->getAddressRepository()->getById($addressId);
            return true;
        } catch (NoSuchEntityException $e) {
            return false;
        }
    }

    /**
     * @param array<string, string> $data
     */
    private function updateAddressInDatabase(int $addressId, array $data): void
    {
        $resourceConnection = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $resourceConnection->getConnection()->update(
            $resourceConnection->getTableName('customer_address_entity'),
            $data,
            ['entity_id = ?' => $addressId]
        );
        Bootstrap::getObjectManager()->get(AddressRegistry::class)->remove($addressId);
    }

    private function reindexCustomerGrid(): void
    {
        $indexer = Bootstrap::getObjectManager()->get(IndexerRegistry::class)->get(Customer::CUSTOMER_GRID_INDEXER_ID);
        if ($indexer->isScheduled()) {
            $this->markTestSkipped('Customer grid indexer is set to "Update by schedule"');
        }

        $indexer->reindexAll();
    }

    /**
     * @return array<string, mixed>
     */
    private function getCustomerGridRow(int $customerId): array
    {
        $resourceConnection = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resourceConnection->getConnection();
        $select = $connection->select()
            ->from($resourceConnection->getTableName('customer_grid_flat'))
            ->where('entity_id = ?', $customerId);

        return (array)$connection->fetchRow($select);
    }

    private function getCustomerRepository(): CustomerRepositoryInterface
    {
        return Bootstrap::getObjectManager()->get(CustomerRepositoryInterface::class);
    }

    private function getAddressRepository(): AddressRepositoryInterface
    {
        return Bootstrap::getObjectManager()->get(AddressRepositoryInterface::class);
    }
}
