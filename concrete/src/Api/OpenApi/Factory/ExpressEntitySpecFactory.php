<?php

namespace Concrete\Core\Api\OpenApi\Factory;

use Concrete\Core\Api\OpenApi\Parameter\Parameter;
use Concrete\Core\Api\OpenApi\SpecSchema;
use Concrete\Core\Entity\Express\Entity;
use Concrete\Core\Api\Attribute\AttributeApiHandler;
use Concrete\Core\Api\OpenApi\JsonSchemaRefContent;
use Concrete\Core\Api\OpenApi\Parameter\AfterParameter;
use Concrete\Core\Api\OpenApi\Parameter\IncludesParameter;
use Concrete\Core\Api\OpenApi\Parameter\LimitParameter;
use Concrete\Core\Api\OpenApi\Parameter\SiteParameter;
use Concrete\Core\Api\OpenApi\SpecComponents;
use Concrete\Core\Api\OpenApi\SpecFragment;
use Concrete\Core\Api\OpenApi\SpecModel;
use Concrete\Core\Api\OpenApi\SpecPath;
use Concrete\Core\Api\OpenApi\SpecProperty;
use Concrete\Core\Api\OpenApi\SpecPropertyRef;
use Concrete\Core\Api\OpenApi\SpecPropertyRefItems;
use Concrete\Core\Api\OpenApi\SpecRequestBody;
use Concrete\Core\Api\OpenApi\SpecResponse;
use Concrete\Core\Api\OpenApi\SpecSecurity;
use Concrete\Core\Entity\Express\ManyToOneAssociation;
use Concrete\Core\Entity\Express\OneToOneAssociation;
use Concrete\Core\Entity\Express\OneToManyAssociation;
use Concrete\Core\Entity\Express\ManyToManyAssociation;
use Concrete\Core\Api\OpenApi\SpecSecurityScheme;
use Concrete\Core\Api\OpenApi\WrappedJsonSchemaRefArrayContent;
use Concrete\Core\Api\OpenApi\WrappedJsonSchemaRefContent;

class ExpressEntitySpecFactory
{

    const API_PREFIX = '/ccm/api/1.0';

    protected function addReadSchema(Entity $object)
    {
        $schemaName = camelcase($object->getHandle());
        $model = new SpecModel($schemaName, $schemaName, sprintf('An entry of the %s entity', $object->getName()));
        $model
            ->addProperty(new SpecProperty('id', 'Entry public identifier', 'string'))
            ->addProperty(new SpecProperty('date_added', 'Date Added', 'string', 'date'))
            ->addProperty(new SpecProperty('date_last_updated', 'Date Last Updated', 'string', 'date'))
            ->addProperty(new SpecProperty('label', 'Label', 'string'))
            ->addProperty(new SpecProperty('url', 'URL', 'string'))
            ->addProperty(new SpecProperty('site_id', 'ID of the site whose entries this one is kept with, NULL where the entity keeps the entries of every site together', 'integer', 'int64'))
            ->addProperty(
                $this->buildIncludeProperty(
                    'author',
                    'Author, where the includes parameter asks for it',
                    new SpecPropertyRef('/components/schemas/User')
                )
            );

        foreach ($object->getAttributes() as $attribute) {
            $model->addProperty(
                $this->buildIncludeProperty(
                    $attribute->getAttributeKeyHandle(),
                    sprintf('%s, where the includes parameter asks for it', $attribute->getAttributeKeyDisplayName()),
                    new SpecPropertyRef('/components/schemas/CustomAttribute')
                )
            );
        }

        foreach ($object->getAssociations() as $association) {
            $target = $association->getTargetEntity();
            $title = sprintf('%s, where the includes parameter asks for it', $target->getName());
            $schema = '/components/schemas/' . $this->getEntrySchema($target);
            if ($association instanceof ManyToOneAssociation || $association instanceof OneToOneAssociation) {
                $model->addProperty(
                    $this->buildIncludeProperty(
                        $association->getTargetPropertyName(),
                        $title,
                        new SpecPropertyRef($schema)
                    )
                );
            } else {
                if ($association instanceof OneToManyAssociation || $association instanceof ManyToManyAssociation) {
                    $model->addProperty(
                        $this->buildIncludeProperty(
                            $association->getTargetPropertyName(),
                            $title,
                            'array',
                            new SpecPropertyRefItems($schema)
                        )
                    );
                }
            }
        }
        $components = new SpecComponents();
        $components->addModel($model);
        return $components;
    }

    /**
     * Get the name of the schema that describes an entry of the entity the associated entries belong
     * to: the entities this specification builds a schema of are the ones the API serves, and the
     * entries of any other one carry the fields every entry has.
     */
    protected function getEntrySchema(Entity $target): string
    {
        if ($target->getIncludeInRestApi() && $target->isPublished()) {
            return camelcase($target->getHandle());
        }

        return 'ExpressEntry';
    }

    /**
     * @param string|\Concrete\Core\Api\OpenApi\SpecPropertyRef $type
     * @param \Concrete\Core\Api\OpenApi\SpecPropertyRefItems|null $items the schema of the elements, where the resource is a list of them
     */
    protected function buildIncludeProperty(string $key, string $title, $type, $items = null): SpecProperty
    {
        return (new SpecProperty($key, $title, 'object'))
            ->addObjectProperty(new SpecProperty('data', $title, $type, null, $items));
    }

    protected function addCreateSchema(SpecComponents $components, Entity $object)
    {
        $modelName = 'New' . ucfirst(camelcase($object->getHandle()));
        $requestBody = new SpecRequestBody(
            $modelName,
            sprintf('Creating a %s object', $object->getName())
        );

        $model = new SpecModel($modelName, $modelName, sprintf('An entry to add to the %s entity', $object->getName()));

        foreach ($object->getAttributes() as $attribute) {
            $handler = AttributeApiHandler::forController($attribute->getController());
            $model->addProperty($handler->getApiSpecProperty($attribute));
        }

        foreach ($object->getAssociations() as $association) {
            if ($association instanceof ManyToOneAssociation || $association instanceof OneToOneAssociation) {
                $model->addProperty(
                    new SpecProperty(
                        $association->getTargetPropertyName(),
                        sprintf('%s, named by the public identifier of the entry', $association->getTargetEntity()->getName()),
                        'string',
                        'uuid',
                    )
                );
            } else {
                if ($association instanceof OneToManyAssociation || $association instanceof ManyToManyAssociation) {
                    $model->addProperty(
                        new SpecProperty(
                            $association->getTargetPropertyName(),
                            sprintf('%s, named by the public identifier of each entry', $association->getTargetEntity()->getName()),
                            'array',
                            null,
                            ['type' => 'string', 'format' => 'uuid'],
                        )
                    );
                }
            }
        }

        $components->addRequestBody($requestBody);
        $components->addModel($model);


        return $components;
    }

    protected function getIncludesForObject(Entity $object)
    {
        $includes = ['author'];
        foreach ($object->getAttributes() as $attribute) {
            $includes[] = $attribute->getAttributeKeyHandle();
        }
        foreach ($object->getAssociations() as $association) {
            $includes[] = $association->getTargetPropertyName();
        }
        return $includes;
    }

    protected function addList(SpecFragment $spec, Entity $object)
    {
        $handle = $object->getPluralHandle();
        $path = self::API_PREFIX . '/' . $handle;
        $includes = $this->getIncludesForObject($object);
        $spec->addPath(
            (new SpecPath(
                $path,
                'GET',
                $handle,
                sprintf('Returns a list of %s objects, sorted by last updated descending.', $object->getName())
            ))
                ->setOperationId('get' . camelcase($handle))
                ->setSecurity(new SpecSecurity('authorization', [$handle . ':read']))
                ->addParameter(new LimitParameter())
                ->addParameter(new AfterParameter())
                ->addParameter(new IncludesParameter($includes))
                ->addParameter(new SiteParameter())
                ->addResponse(
                    new SpecResponse(
                        200,
                        sprintf('An array of %s objects.', $object->getName()),
                        new WrappedJsonSchemaRefArrayContent(
                            '/components/schemas/' . camelcase($object->getHandle()),
                            '/components/schemas/IntegerCursorMeta'
                        )
                    )
                )
        );
        return $spec;
    }

    protected function addRead(SpecFragment $spec, Entity $object)
    {
        $handle = $object->getPluralHandle();
        $path = self::API_PREFIX . '/' . $handle . '/{uuid}';
        $includes = $this->getIncludesForObject($object);
        $spec->addPath(
            (new SpecPath(
                $path,
                'GET',
                $handle,
                sprintf('Find a %s by its public identifier.', $object->getName())
            ))
                ->setOperationId('get' . camelcase($object->getHandle()) . 'ByUuid')
                ->addParameter(
                    new Parameter('uuid', 'path', 'The public identifier/uuid of the entry.', new SpecSchema('string', 'string'), true)
                )
                ->addParameter(new IncludesParameter($includes))
                ->setSecurity(new SpecSecurity('authorization', [$handle . ':read']))
                ->addResponse(
                    new SpecResponse(
                        200,
                        sprintf('The %s object.', $object->getName()),
                        new WrappedJsonSchemaRefContent('/components/schemas/' . camelcase($object->getHandle()))
                    )
                )
        );
        return $spec;
    }

    protected function addCreate(SpecFragment $spec, Entity $object)
    {
        $handle = $object->getPluralHandle();
        $path = self::API_PREFIX . '/' . $handle;

        $specPath = (new SpecPath(
            $path,
            'POST',
            $handle,
            sprintf('Add %s object.', $object->getName())
        ));

        $specPath
            ->setOperationId('add' . camelcase($object->getHandle()))
            ->setSecurity(new SpecSecurity('authorization', [$handle . ':add']))
            ->addParameter(new SiteParameter())
            ->addResponse(
                new SpecResponse(
                    200,
                    sprintf('The %s object.', $object->getName()),
                    new WrappedJsonSchemaRefContent('/components/schemas/' . camelcase($object->getHandle()))
                )
            );

        $specPath->setRequestBody(
            new SpecRequestBody('New' . ucfirst(camelcase($object->getHandle())))
        );

        $spec->addPath($specPath);
        return $spec;
    }

    protected function addUpdate(SpecFragment $spec, Entity $object)
    {
        $handle = $object->getPluralHandle();
        $path = self::API_PREFIX . '/' . $handle . '/{uuid}';

        $specPath = (new SpecPath(
            $path,
            'PUT',
            $handle,
            sprintf('Updates %s object.', $object->getName())
        ));

        $specPath
            ->setOperationId('update' . camelcase($object->getHandle()) . 'ByUuid')
            ->setSecurity(new SpecSecurity('authorization', [$handle . ':update']))
            ->addParameter(new Parameter('uuid', 'path', 'The public identifier/uuid of the entry.', new SpecSchema('string', 'string'), true))
            ->addResponse(
                new SpecResponse(
                    200,
                    sprintf('The %s object.', $object->getName()),
                    new WrappedJsonSchemaRefContent('/components/schemas/' . camelcase($object->getHandle()))
                )
            );

        $specPath->setRequestBody(
            new SpecRequestBody('New' . ucfirst(camelcase($object->getHandle())))
        );

        $spec->addPath($specPath);
        return $spec;
    }

    protected function addDelete(SpecFragment $spec, Entity $object)
    {
        $handle = $object->getPluralHandle();
        $path = self::API_PREFIX . '/' . $handle . '/{uuid}';
        $spec->addPath(
            (new SpecPath(
                $path,
                'DELETE',
                $handle,
                sprintf('Delete a %s.', $object->getName())
            ))
                ->setOperationId('delete' . camelcase($object->getHandle()) . 'ByUuid')
                ->addParameter(
                    new Parameter('uuid', 'path', 'The public identifier/uuid of the entry.', new SpecSchema('string', 'string'), true)
                )
                ->setSecurity(new SpecSecurity('authorization', [$handle . ':delete']))
                ->addResponse(
                    new SpecResponse(
                        200,
                        sprintf('The deleted %s entry.', $object->getName()),
                        new JsonSchemaRefContent('/components/schemas/DeletedResponse')
                    )
                )
        );
        return $spec;
    }

    protected function addScopes(SpecFragment $spec, Entity $object)
    {
        $spec->addSecurityScheme(
            new SpecSecurityScheme(
                'authorization', [
                sprintf('%s:read', $object->getPluralHandle()) =>
                    sprintf('Read %s information', $object->getName())
            ]
            ),
        );
        $spec->addSecurityScheme(
            new SpecSecurityScheme(
                'authorization', [
                sprintf('%s:add', $object->getPluralHandle()) =>
                    sprintf('Add %s information', $object->getName())
            ]
            ),
        );
        $spec->addSecurityScheme(
            new SpecSecurityScheme(
                'authorization', [
                sprintf('%s:update', $object->getPluralHandle()) =>
                    sprintf('Update %s information', $object->getName())
            ]
            ),
        );
        $spec->addSecurityScheme(
            new SpecSecurityScheme(
                'authorization', [
                sprintf('%s:delete', $object->getPluralHandle()) =>
                    sprintf('Delete %s', $object->getName())
            ]
            ),
        );
        return $spec;
    }

    public function build(Entity $object)
    {
        $spec = new SpecFragment();
        $components = $this->addReadSchema($object);
        $components = $this->addCreateSchema($components, $object);
        $spec->setComponents($components);
        $this->addList($spec, $object);
        $this->addCreate($spec, $object);
        $this->addUpdate($spec, $object);
        $this->addRead($spec, $object);
        $this->addDelete($spec, $object);
        $this->addScopes($spec, $object);
        return $spec;
    }

}
