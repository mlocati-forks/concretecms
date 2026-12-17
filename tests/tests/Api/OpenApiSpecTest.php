<?php

declare(strict_types=1);

namespace Concrete\Tests\Api;

use Concrete\Core\Api\OpenApi\SourceRegistry;
use Concrete\Core\Api\OpenApi\SpecGenerator;
use Concrete\Core\Entity\OAuth\Client;
use Concrete\Core\Entity\OAuth\Scope;
use Concrete\Tests\TestCase;
use Doctrine\Common\Collections\ArrayCollection;
use OpenApi\Generator;

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * A path missing from the generated specification exists neither for a client nor among the OAuth scopes.
 */
class OpenApiSpecTest extends TestCase
{
    /**
     * @var \OpenApi\Annotations\OpenApi|null
     */
    private static $spec;

    public function testTheBlockTypePathsAreInTheSpec(): void
    {
        $paths = [];
        foreach (self::getSpec()->paths as $path) {
            $paths[] = $path->path;
        }

        static::assertContains('/ccm/api/1.0/block_types', $paths);
        static::assertContains('/ccm/api/1.0/block_types/{blockTypeHandle}', $paths);
    }

    public function testTheOpenApiPathIsInTheSpec(): void
    {
        $paths = [];
        foreach (self::getSpec()->paths as $path) {
            $paths[] = $path->path;
        }

        static::assertContains('/ccm/api/1.0/system/openapi', $paths);
    }

    /**
     * @return array<int,string[]>
     */
    public static function provideNewScopes(): array
    {
        return [
            ['definitions:read'],
            ['system:openapi:read'],
        ];
    }

    /**
     * @dataProvider provideNewScopes
     */
    public function testTheScopeIsInTheSpec(string $expectedScope): void
    {
        $scopes = [];
        foreach (self::getSpec()->components->securitySchemes as $scheme) {
            foreach ($scheme->flows[0]->scopes as $scope => $description) {
                $scopes[] = $scope;
            }
        }

        static::assertContains($expectedScope, $scopes);
    }

    public function testAClientWithCustomScopesIsOfferedOnlyItsScopes(): void
    {
        $scope = new Scope();
        $scope->setIdentifier('pages:read');
        $client = new Client();
        $client->setHasCustomScopes(true);
        $client->setScopes(new ArrayCollection([$scope]));

        static::assertSame(
            ['clientCredentials' => [], 'authorization' => ['pages:read']],
            $this->getScopesOfferedTo($client)
        );
    }

    public function testAClientWithoutCustomScopesIsOfferedEveryScope(): void
    {
        $offered = $this->getScopesOfferedTo(new Client());

        static::assertContains('sites:read', $offered['clientCredentials']);
        static::assertContains('pages:read', $offered['authorization']);
        static::assertContains('files:read', $offered['authorization']);
    }

    /**
     * @return array<string, string[]> the scopes of every security scheme
     */
    private function getScopesOfferedTo(Client $client): array
    {
        $sourceRegistry = new SourceRegistry();
        $sourceRegistry->addDefaultSources();
        $generator = $this->getMockBuilder(SpecGenerator::class)->disableOriginalConstructor()->onlyMethods(['getSpec'])->getMock();
        // not the shared spec: the generator changes the one it is given
        $generator->method('getSpec')->willReturn(Generator::scan($sourceRegistry->getSources()));
        $result = [];
        foreach ($generator->getSpecForClient($client)->components->securitySchemes as $scheme) {
            $result[$scheme->securityScheme] = array_keys($scheme->flows[0]->scopes);
        }

        return $result;
    }

    /**
     * Swagger UI shows the title of a schema in place of its name, inside an answer as well as in the
     * list of the schemas: a title that says something else reads as the name of the thing, and what a
     * schema holds belongs to its description.
     */
    public function testEverySchemaIsTitledWithItsName(): void
    {
        $spec = json_decode(json_encode(self::getSpec()), true);
        $offending = [];
        foreach ($spec['components']['schemas'] ?? [] as $name => $schema) {
            $title = $schema['title'] ?? null;
            if ($title !== $name) {
                $offending[$name] = $title;
            }
        }

        static::assertSame([], $offending, 'the title of a schema is its name, and the rest is its description');
    }

    /**
     * The clients generated out of the specification (the MCP server is one) turn a request body into
     * the input schema of an operation, and that has to be a plain object: a body described with oneOf
     * or anyOf makes them generate something they then refuse.
     */
    public function testTheRequestBodiesArePlainObjects(): void
    {
        $spec = json_decode(json_encode(self::getSpec()), true);
        $offending = [];
        foreach ($spec['components']['requestBodies'] ?? [] as $name => $requestBody) {
            foreach ($requestBody['content'] ?? [] as $mediaType => $content) {
                $schema = $content['schema'] ?? [];
                if (isset($schema['$ref'])) {
                    $schema = $spec['components']['schemas'][substr($schema['$ref'], strlen('#/components/schemas/'))] ?? [];
                }
                if (isset($schema['oneOf']) || isset($schema['anyOf'])) {
                    $offending[] = "{$name} ({$mediaType})";
                }
            }
        }

        static::assertSame([], $offending);
    }

    /**
     * Every scope used by an operation must be declared in the security scheme it refers to, since
     * the ones that aren't never reach the OAuth2Scope table.
     *
     * @see \Concrete\Core\Api\Command\SynchronizeScopesCommandHandler
     */
    public function testEveryUsedScopeIsDeclared(): void
    {
        $declared = [];
        foreach (self::getSpec()->components->securitySchemes as $scheme) {
            foreach ($scheme->flows[0]->scopes as $scope => $description) {
                $declared[$scheme->securityScheme][] = $scope;
            }
        }
        $undeclared = [];
        foreach (self::getSpec()->paths as $path) {
            foreach (['get', 'post', 'put', 'delete'] as $method) {
                // swagger-php fills the operations a path doesn't have with a placeholder string
                $operation = $path->{$method};
                if (!is_object($operation) || !is_array($operation->security)) {
                    continue;
                }
                foreach ($operation->security as $security) {
                    foreach ($security as $schemeName => $scopes) {
                        foreach ((array) $scopes as $scope) {
                            if (!in_array($scope, $declared[$schemeName] ?? [], true)) {
                                $undeclared[] = "{$path->path}: {$schemeName}/{$scope}";
                            }
                        }
                    }
                }
            }
        }

        static::assertSame([], $undeclared);
    }

    /**
     * The serializer of this API wraps what an answer is about in a data property, and the answers
     * that don't go through it are the handful listed here, the ones whose controller sends a
     * JsonResponse of its own instead of a resource: an annotation that forgets the envelope, or
     * that adds one here, describes something the endpoint never sends.
     *
     * @return array<int,string[]>
     */
    public static function provideAnswersBuiltByHand(): array
    {
        return [
            ['delete', '/ccm/api/1.0/blocks/{blockID}', 'DeletedResponse'],
            ['delete', '/ccm/api/1.0/files/{fileID}', 'DeletedResponse'],
            ['delete', '/ccm/api/1.0/pages/{pageID}', 'DeletedResponse'],
            ['delete', '/ccm/api/1.0/pages/{pageID}/{areaHandle}/{blockID}', 'DeletedAreaBlockResponse'],
            ['delete', '/ccm/api/1.0/page_versions/{pageID}/{versionID}', 'DeletedResponse'],
            ['delete', '/ccm/api/1.0/users/{userID}', 'DeletedResponse'],
            ['put', '/ccm/api/1.0/pages/{pageID}/{areaHandle}/sort', 'SortedAreaBlocksResponse'],
        ];
    }

    public function testEveryAnswerIsDescribedWithItsEnvelope(): void
    {
        $builtByHand = [];
        foreach ($this->provideAnswersBuiltByHand() as [$method, $path]) {
            $builtByHand[] = "{$method} {$path}";
        }
        $spec = json_decode(json_encode(self::getSpec()), true);
        $bare = [];
        foreach ($spec['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if (in_array("{$method} {$path}", $builtByHand, true)) {
                    continue;
                }
                foreach ($operation['responses'] ?? [] as $code => $response) {
                    $schema = $response['content']['application/json']['schema'] ?? null;
                    if ($schema !== null && !isset($schema['properties']['data'])) {
                        $bare[] = "{$method} {$path}: {$code}";
                    }
                }
            }
        }

        static::assertSame([], $bare, 'These answers are described without the data property the serializer wraps them in: either the annotation forgot it, or the endpoint builds its answer by hand and belongs in provideAnswersBuiltByHand().');
    }

    /**
     * @dataProvider provideAnswersBuiltByHand
     */
    public function testAnAnswerBuiltByHandIsDescribedWithoutOne(string $method, string $path, string $schemaName): void
    {
        $spec = json_decode(json_encode(self::getSpec()), true);
        $schema = $spec['paths'][$path][$method]['responses'][200]['content']['application/json']['schema'];

        static::assertArrayNotHasKey('properties', $schema);
        static::assertSame("#/components/schemas/{$schemaName}", $schema['$ref']);
    }

    /**
     * The answer of a list walked with a cursor carries one, which tells a client what to ask next.
     */
    public function testAListWalkedWithACursorIsDescribedWithIt(): void
    {
        $spec = json_decode(json_encode(self::getSpec()), true);
        $walkedWithACursor = [];
        foreach ($spec['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                foreach ($operation['parameters'] ?? [] as $parameter) {
                    if ($parameter['name'] === 'after') {
                        $walkedWithACursor["{$method} {$path}"] = $operation['responses'][200]['content']['application/json']['schema'];
                    }
                }
            }
        }
        $without = [];
        foreach ($walkedWithACursor as $operation => $schema) {
            $meta = $schema['properties']['meta'] ?? [];
            if (isset($meta['$ref'])) {
                $meta = $spec['components']['schemas'][substr($meta['$ref'], strlen('#/components/schemas/'))] ?? [];
            }
            $cursor = $meta['properties']['cursor']['properties'] ?? null;
            if ($cursor === null || array_keys($cursor) !== ['current', 'prev', 'next', 'count']) {
                $without[] = $operation;
            }
        }

        static::assertNotSame([], $walkedWithACursor);
        static::assertSame([], $without, 'These lists offer an after parameter without describing the cursor their answer carries in meta.cursor.');
    }

    /**
     * A client generated out of the specification (the MCP server is one) builds the address of an
     * endpoint with the parameters it is told about: one that is in the path and is not described, or
     * is described without a schema, can't be filled in.
     */
    public function testEveryPathParameterIsDescribedWithASchema(): void
    {
        $spec = json_decode((string) json_encode(self::getSpec()), true);
        $offending = [];
        foreach (self::getOperations($spec) as $name => [$path, $operation]) {
            $described = [];
            foreach ($operation['parameters'] ?? [] as $parameter) {
                if (isset($parameter['$ref'])) {
                    $parameter = $spec['components']['parameters'][substr($parameter['$ref'], strlen('#/components/parameters/'))] ?? [];
                }
                if (($parameter['in'] ?? null) === 'path') {
                    $described[$parameter['name']] = isset($parameter['schema']);
                }
            }
            preg_match_all('/\{([^}]+)\}/', $path, $matches);
            foreach ($matches[1] as $parameterName) {
                if (($described[$parameterName] ?? false) !== true) {
                    $offending[] = "{$name}: {$parameterName}";
                }
            }
            foreach (array_diff(array_keys($described), $matches[1]) as $parameterName) {
                $offending[] = "{$name}: {$parameterName} is not in the path";
            }
        }

        static::assertSame([], $offending);
    }

    /**
     * A scope that no operation asks for is offered to the administrators and to the users granting
     * an access, and it gives nothing.
     */
    public function testEveryDeclaredScopeIsUsed(): void
    {
        $spec = json_decode((string) json_encode(self::getSpec()), true);
        $used = [];
        foreach (self::getOperations($spec) as [$path, $operation]) {
            foreach ($operation['security'] ?? [] as $security) {
                foreach ($security as $schemeName => $scopes) {
                    $used[$schemeName] = array_merge($used[$schemeName] ?? [], $scopes);
                }
            }
        }
        $unused = [];
        foreach ($spec['components']['securitySchemes'] as $schemeName => $scheme) {
            foreach ($scheme['flows'] as $flow) {
                foreach (array_diff(array_keys($flow['scopes']), $used[$schemeName] ?? []) as $scope) {
                    $unused[] = "{$schemeName}/{$scope}";
                }
            }
        }
        sort($unused);

        static::assertSame(
            [
                // No endpoint updates a block by its ID alone: a block is updated in the area of its page
                'authorization/blocks:update',
                // The scope of OpenID Connect: it asks for an ID token, not for an endpoint
                'authorization/openid',
            ],
            $unused
        );
    }

    public function testEveryReferencedSchemaExists(): void
    {
        $defined = [];
        foreach (self::getSpec()->components->schemas as $schema) {
            $defined[] = $schema->schema;
        }
        $referenced = [];
        foreach ($this->findRefs(json_decode(json_encode(self::getSpec()), true)) as $ref) {
            if (strpos($ref, '#/components/schemas/') === 0) {
                $referenced[] = substr($ref, strlen('#/components/schemas/'));
            }
        }

        static::assertSame([], array_values(array_unique(array_diff($referenced, $defined))));
    }

    /**
     * @return \OpenApi\Annotations\OpenApi
     */
    private static function getSpec()
    {
        if (self::$spec === null) {
            $sourceRegistry = new SourceRegistry();
            $sourceRegistry->addDefaultSources();
            self::$spec = Generator::scan($sourceRegistry->getSources());
        }

        return self::$spec;
    }

    /**
     * @param array $spec the specification, as the array a client reads
     *
     * @return array<string, array{string, array}> the path and the description of every operation, by method and path
     */
    private static function getOperations(array $spec): array
    {
        $result = [];
        foreach ($spec['paths'] as $path => $operations) {
            foreach (['get', 'post', 'put', 'delete', 'patch'] as $method) {
                if (is_array($operations[$method] ?? null)) {
                    $result[strtoupper($method) . ' ' . $path] = [$path, $operations[$method]];
                }
            }
        }

        return $result;
    }

    /**
     * @param mixed $data
     *
     * @return string[]
     */
    private function findRefs($data): array
    {
        $result = [];
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                if ($key === '$ref' && is_string($value)) {
                    $result[] = $value;
                } else {
                    $result = array_merge($result, $this->findRefs($value));
                }
            }
        }

        return $result;
    }
}
