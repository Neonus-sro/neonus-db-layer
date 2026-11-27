<?php

namespace Neonus\DbLayer\Repository;

use Neonus\DbLayer\Entity\BaseEntity;
use Neonus\DbLayer\Lib\EntityFactory;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Neonus\DbLayer\Interfaces\RepositoryInterface;

/**
 * @template T of BaseEntity
 */
abstract class BaseRepository implements RepositoryInterface
{
    /** @var Connection */
    protected $db;

    /** @var EntityFactory */
    protected $factory;

    /** @var array<string, string[]> nullable column names per table */
    private static array $nullableColumns = [];

    /**
     * BaseRepository constructor.
     * @param Connection $connection
     * @param EntityFactory $factory
     * @throws \Exception
     */
    public function __construct(Connection $connection, EntityFactory $factory)
    {
        $this->db = $connection;
        $this->factory = $factory;

        if (static::TABLE_NAME === '' || !defined('static::TABLE_NAME')) {
            throw new \Exception('Constant TABLE_NAME must be defined.');
        }
        if (static::ENTITY_NAME === '' || !defined('static::ENTITY_NAME')) {
            throw new \Exception('Constant ENTITY_NAME must be defined.');
        }
    }

    /**
     * Get record by ID.
     *
     * @param int $id
     * @return T|bool
     * @throws \Doctrine\DBAL\Exception
     */
    public function get(int $id): mixed
    {
        $stmt = $this->db->executeQuery('SELECT * FROM ' . $this->getTableName() . ' WHERE id = ?', [$id]);

        if ($data = $stmt->fetchAssociative()) {
            return $this->factory->create($this->getEntityName(), $data);
        } else {
            return false;
        }
    }

    /**
     * Delete record by ID.
     *
     * @param int $id
     * @return int Number of deleted records
     * @throws \Doctrine\DBAL\Exception
     */
    public function delete(int $id): int
    {
        return $this->db->delete($this->getTableName(), ['id' => $id]);
    }

    /**
     * @param string $url
     * @return T|bool
     * @throws \Doctrine\DBAL\Exception
     */
    public function getByUrl(string $url): mixed
    {
        $stmt = $this->db->executeQuery('SELECT * FROM ' . $this->getTableName() . ' WHERE url = ?', [$url]);
        if ($data = $stmt->fetchAssociative()) {
            return $this->factory->create($this->getEntityName(), $data);
        } else {
            return false;
        }
    }

    /**
     * Persist entity to database.
     *
     * @param BaseEntity $entity
     * @return int
     * @throws \Doctrine\DBAL\Exception
     */
    public function persist(BaseEntity $entity, bool $forceInsert = false)
    {
        $data = $entity->toArray();
        $types = $this->getTypes($data);
        if ($entity->getId() && !$forceInsert) {
            $id = $data['id'];
            unset($data['id']);

            // toArray() leaves out null properties, so a cleared field would keep its old value.
            // Write NULL explicitly into nullable columns whose property is null.
            foreach ($this->getNullableColumns() as $column) {
                if (!array_key_exists($column, $data) && $this->isNullProperty($entity, $column)) {
                    $data[$column] = null;
                }
            }
            if ($data === []) {
                return 0;
            }
            $types = $this->getTypes($data);

            return $this->db->update($this->getTableName(), $data, ['id' => $id], $types);
        } else {
            // Remove ID from data if it's 0 (new entity)
            if (isset($data['id']) && $data['id'] == 0) {
                unset($data['id']);
                unset($types['id']);
            }

            $res = $this->db->insert($this->getTableName(), $data, $types);

            // Fill in entity ID, if exists
            if (!$entity->getId() && $id = $this->db->lastInsertId()) {
                $entity->setId($id);
            }
            return $res;
        }
    }

    /**
     * Delete all records from the table.
     *
     * @return int Number of deleted records
     * @throws \Doctrine\DBAL\Exception
     */
    public function deleteAll(): int
    {
        return $this->db->executeStatement('DELETE FROM ' . $this->getTableName());
    }

    /**
     * Names of the nullable columns of the table (without id), read from the schema once per table.
     *
     * @return string[]
     */
    protected function getNullableColumns(): array
    {
        $table = $this->getTableName();
        if (!isset(self::$nullableColumns[$table])) {
            $columns = [];
            foreach ($this->db->createSchemaManager()->listTableColumns($table) as $column) {
                if (!$column->getNotnull() && strtolower($column->getName()) !== 'id') {
                    $columns[] = $column->getName();
                }
            }
            self::$nullableColumns[$table] = $columns;
        }

        return self::$nullableColumns[$table];
    }

    /**
     * True if the entity declares the property, it is initialized and its value is null.
     */
    private function isNullProperty(BaseEntity $entity, string $name): bool
    {
        for ($class = new \ReflectionClass($entity); $class; $class = $class->getParentClass() ?: null) {
            if ($class->hasProperty($name)) {
                $property = $class->getProperty($name);
                if ($property->getDeclaringClass()->getName() === $class->getName()) {
                    return $property->isInitialized($entity) && $property->getValue($entity) === null;
                }
            }
        }

        return false;
    }

    public function getTypes(array $data)
    {
        $res = [];
        foreach ($data as $key => $value) {
            if (is_bool($value)) {
                $res[$key] = ParameterType::BOOLEAN;
            }
        }
        return $res;
    }

    private function getEntityName(): string
    {
        return $this::ENTITY_NAME;
    }

    private function getTableName(): string
    {
        return $this::TABLE_NAME;
    }

    /**
     * Get the database connection
     */
    public function getDb(): Connection
    {
        return $this->db;
    }
}
