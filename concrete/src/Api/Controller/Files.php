<?php

namespace Concrete\Core\Api\Controller;

use Concrete\Core\Attribute\Category\FileCategory;
use Concrete\Core\File\File;
use Concrete\Core\File\FileList;
use Concrete\Core\File\Filesystem;
use Concrete\Core\File\Incoming;
use Concrete\Core\File\Import\FileImporter;
use Concrete\Core\File\Import\ImportException;
use Concrete\Core\File\Service\VolatileDirectory;
use Concrete\Core\File\ValidationService;
use Concrete\Core\File\Import\RemoteFileDownloader;
use Concrete\Core\Error\UserMessageException;
use Concrete\Core\File\Import\ImportOptions;
use Concrete\Core\Permission\Checker;
use Concrete\Core\Search\Pagination\PagerPagination;
use Concrete\Core\Tree\Node\Node;
use Concrete\Core\Tree\Node\Type\FileFolder;
use Concrete\Core\Api\ApiController;
use Concrete\Core\Api\Attribute\AttributeValueMapFactory;
use Concrete\Core\File\Search\ColumnSet\Column\FileVersionDateAddedColumn;
use Concrete\Core\Api\Cursor\StringCursor;
use Concrete\Core\Api\File\SetAccess;
use Concrete\Core\Api\Fractal\Transformer\FileTransformer;
use Concrete\Core\Api\Fractal\Transformer\IncomingFileTransformer;
use Concrete\Core\Api\Resources;
use Concrete\Core\Api\Traits\SetListLimitFromQueryTrait;
use League\Flysystem\FileNotFoundException;
use League\Fractal\Resource\Collection;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Throwable;

class Files extends ApiController
{

    use SetListLimitFromQueryTrait;

    /**
     * @var array|null
     */
    private $postedValues = null;

    /**
     * @OA\Get(
     *     path="/ccm/api/1.0/files/{fileID}",
     *     tags={"files"},
     *     operationId="getFileById",
     *     summary="Find a file by its ID",
     *     security={
     *         {"authorization": {"files:read"}}
     *     },
     *     @OA\Parameter(
     *         name="fileID",
     *         in="path",
     *         description="The file to return, named by UUID, or by ID when the UUID is missing",
     *         required=true,
     *         @OA\Schema(
     *             oneOf={
     *                 @OA\Schema(type="string", format="uuid"),
     *                 @OA\Schema(type="integer", format="int64")
     *             }
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="includes",
     *         in="query",
     *         explode=false,
     *         @OA\Schema(
     *             type="array",
     *             @OA\Items(type="string", enum={"custom_attributes", "sets"})
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", ref="#/components/schemas/File")
     *         ),
     *     ),
     *     @OA\Response(
     *         response=403,
     *         description="You do not have the proper permissions to access this resource."
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="File not found"
     *     ),
     * )
     */
    public function read($fileID)
    {
        $file = File::getByUUIDOrID($fileID);
        if (!$file) {
            return $this->error(t('File not found.'), 404);
        } else {
            $permissions = new Checker($file);
            if (!$permissions->canViewFileInFileManager()) {
                return $this->error(t('You do not have access to read properties about this file.'), 403);
            }
        }

        return $this->transform($file, new FileTransformer(), Resources::RESOURCE_FILES);
    }

    /**
     * @OA\Get(
     *     path="/ccm/api/1.0/files",
     *     tags={"files"},
     *     operationId="getFiles",
     *     summary="Returns a list of file objects, sorted by last updated descending. The most recent file objects appear first.",
     *     security={
     *         {"authorization": {"files:read"}}
     *     },
     *     @OA\Parameter(
     *         name="limit",
     *         in="query",
     *         description="The number of objects to return. Must be 100 or less. Defaults to 10.",
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="search",
     *         in="query",
     *         description="Search files by keyword",
     *         @OA\Schema(
     *             type="string"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="set",
     *         in="query",
     *         description="The ID of a file set, which GET /file_sets names, to hand over the files gathered in it alone",
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="after",
     *         in="query",
     *         description="The current object to start at, named by UUID, or by ID when the UUID is missing",
     *         @OA\Schema(
     *             oneOf={
     *                 @OA\Schema(type="string", format="uuid"),
     *                 @OA\Schema(type="integer", format="int64")
     *             }
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="includes",
     *         in="query",
     *         explode=false,
     *         @OA\Schema(
     *             type="array",
     *             @OA\Items(type="string", enum={"custom_attributes", "sets"})
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/File")
     *             ),
     *             @OA\Property(property="meta", ref="#/components/schemas/StringCursorMeta")
     *         ),
     *     ),
     * )
     */
    public function listFiles()
    {
        $list = new FileList();
        $list->setPermissionsChecker(
            function ($file) {
                $fp = new Checker($file);
                return $fp->canViewFileInFileManager();
            }
        );
        if (($search = trim((string) $this->request->get('search'))) !== '') {
            $list->filterByKeywords($search);
        }
        if (($set = trim((string) $this->request->get('set'))) !== '') {
            $fileSet = $this->app->make(SetAccess::class)->getSet($set);
            if ($fileSet === null) {
                return $this->error(t('File set not found.'), 404);
            }
            $list->filterBySet($fileSet);
        }
        $fileVersionColumn = new FileVersionDateAddedColumn();
        $fileVersionColumn->setColumnSortDirection('desc');
        // a file of an installation older than version 9 has no UUID, and is walked by its ID
        $cursor = new StringCursor(static function ($file) {
            return $file->hasFileUUID() ? (string) $file->getFileUUID() : (string) $file->getFileID();
        });
        $list->sortBySearchColumn($fileVersionColumn);
        $cursor->startAfter($this->request, $list, $fileVersionColumn, static function ($currentCursor) {
            return File::getByUUIDOrID($currentCursor);
        });

        $pagination = new PagerPagination($list);
        $this->addLimitToPaginationIfSpecified($pagination, $this->request);

        $results = $pagination->getCurrentPageResults();
        $resource = new Collection($results, new FileTransformer(), Resources::RESOURCE_FILES);
        $cursor->describe($this->request, $results, $resource);

        return $resource;
    }

    /**
     * @OA\Post(
     *     path="/ccm/api/1.0/files",
     *     tags={"files"},
     *     operationId="addFile",
     *     summary="Adds a file object.",
     *     security={
     *         {"authorization": {"files:add"}}
     *     },
     *     @OA\RequestBody(ref="#/components/requestBodies/NewFile"),
     *     @OA\Response(
     *         response=200,
     *         description="Successful files operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", ref="#/components/schemas/File"),
     *             @OA\Property(property="meta", ref="#/components/schemas/NewFileMeta")
     *         ),
     *     ),
     * )
     */
    public function add()
    {
        $folder = $this->getDestinationFolder($this->getPostedValue('folder'));
        if (!$folder instanceof FileFolder) {
            return $this->error(t('Unable to find specified folder'), 400);
        }
        $fp = new Checker($folder);
        if (!$fp->canAddFiles()) {
            return $this->error(t("You don't have the permission to upload to %s", $folder->getTreeNodeDisplayName()), 403);
        }
        $uploadedFile = $this->request->files->get('file');
        $contents = $this->getPostedValue('contents');
        $url = trim((string) $this->getPostedValue('url'));
        $incomingFilename = trim((string) $this->getPostedValue('incoming_filename'));
        $filename = trim((string) $this->getPostedValue('filename'));
        $ways = array_keys(array_filter([
            'file' => $uploadedFile instanceof UploadedFile,
            'contents' => is_string($contents) && $contents !== '',
            'url' => $url !== '',
            'incoming_filename' => $incomingFilename !== '',
        ]));
        if (count($ways) > 1) {
            return $this->error(t('A file is added in one way at a time, and this request asks for more than one: %s.', implode(', ', $ways)), 400);
        }
        switch ($ways[0] ?? '') {
            case 'file':
                if ($filename !== '') {
                    return $this->error(t('An uploaded file keeps the name it is sent with: filename holds for the other ways of adding a file.'), 400);
                }
                if ($post_max_size = $this->app->make('helper/number')->getBytes(ini_get('post_max_size'))) {
                    $contentLength = (int) $this->request->server->get('CONTENT_LENGTH', 0);
                    if ($contentLength > 0 && $post_max_size < $contentLength) {
                        return $this->error(ImportException::describeErrorCode(ImportException::E_FILE_EXCEEDS_POST_MAX_FILE_SIZE), 400);
                    }
                }
                if (!$uploadedFile->isValid()) {
                    return $this->error(ImportException::describeErrorCode($uploadedFile->getError()), 400);
                }
                $localFilename = $uploadedFile->getPathname();
                $concreteFilename = $uploadedFile->getClientOriginalName();
                if (!$this->app->make(ValidationService::class)->extension($concreteFilename)) {
                    return $this->error(ImportException::describeErrorCode(ImportException::E_FILE_INVALID_EXTENSION), 400);
                }
                break;
            case 'contents':
                $concreteFilename = $filename;
                if ($concreteFilename === '') {
                    return $this->error(t('You must specify the name of the file.'), 400);
                }
                $concreteFilename = basename($concreteFilename);
                if (!$this->app->make(ValidationService::class)->extension($concreteFilename)) {
                    return $this->error(ImportException::describeErrorCode(ImportException::E_FILE_INVALID_EXTENSION), 400);
                }
                $decoded = base64_decode($contents, true);
                if ($decoded === false) {
                    return $this->error(t('The contents of the file must be base64-encoded.'), 400);
                }
                // the volatile directory must be kept alive until the file has been imported
                $volatileDirectory = $this->app->make(VolatileDirectory::class);
                $localFilename = $volatileDirectory->getPath() . '/upload';
                if (@file_put_contents($localFilename, $decoded) === false) {
                    return $this->error(t('Failed to save the contents of the file.'), 500);
                }
                break;
            case 'url':
                // the volatile directory must be kept alive until the file has been imported
                $volatileDirectory = $this->app->make(VolatileDirectory::class);
                try {
                    $localFilename = $this->app->make(RemoteFileDownloader::class)->download($url, $volatileDirectory->getPath(), null, $filename);
                } catch (UserMessageException $x) {
                    return $this->error($x->getMessage(), 400);
                }
                // the downloader named the file after the received filename parameter, or after the URL when it's empty
                $concreteFilename = basename($localFilename);
                break;
            case 'incoming_filename':
                $incoming = $this->app->make(Incoming::class);
                if (!$this->isInIncomingDirectory($incoming, $incomingFilename)) {
                    return $this->error(t("The file \"%s\" can't be found in the incoming directory.", $incomingFilename), 400);
                }
                $concreteFilename = $filename === '' ? $incomingFilename : basename($filename);
                if (!$this->app->make(ValidationService::class)->extension($concreteFilename)) {
                    return $this->error(ImportException::describeErrorCode(ImportException::E_FILE_INVALID_EXTENSION), 400);
                }
                break;
            default:
                return $this->error(ImportException::describeErrorCode(ImportException::E_FILE_INVALID), 400);
        }
        $cf = $this->app->make('helper/file');
        if (!$fp->canAddFileType($cf->getExtension($concreteFilename))) {
            return $this->error(ImportException::describeErrorCode(ImportException::E_FILE_INVALID_EXTENSION), 403);
        }

        /**
         * @var $importer FileImporter
         * @var $importOptions ImportOptions
         */
        $importer = $this->app->make(FileImporter::class);
        $importOptions = $this->app->make(ImportOptions::class);
        $importOptions->setImportToFolder($folder);
        try {
            $version = $incomingFilename === ''
                ? $importer->importLocalFile($localFilename, $concreteFilename, $importOptions)
                : $importer->importFromIncoming($incomingFilename, $concreteFilename, $importOptions);
        } catch (ImportException $x) {
            return $this->error($x->getMessage(), 400);
        }
        $resource = $this->transform($version->getFile(), new FileTransformer(), Resources::RESOURCE_FILES);
        if ($incomingFilename !== '' && $this->getPostedValue('remove_from_incoming')) {
            $resource->setMetaValue('removed_from_incoming', $this->removeFromIncoming($incoming, $incomingFilename));
        }

        return $resource;
    }

    /**
     * @OA\Get(
     *     path="/ccm/api/1.0/files/incoming",
     *     tags={"files"},
     *     operationId="getIncomingFiles",
     *     summary="List the files of the incoming directory, the ones POST /files adds by their incoming_filename",
     *     security={
     *         {"authorization": {"files:add"}}
     *     },
     *     @OA\Parameter(
     *         name="folder",
     *         in="query",
     *         description="ID of the file folder the files would be added to, which is the one asked for the permission to add them. Left out, it is the root folder of the file manager.",
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/IncomingFile")
     *             )
     *         ),
     *     ),
     *     @OA\Response(
     *         response=400,
     *         description="Folder not found"
     *     ),
     *     @OA\Response(
     *         response=403,
     *         description="You do not have the permission to add files to that folder"
     *     ),
     * )
     */
    public function listIncomingFiles()
    {
        $folder = $this->getDestinationFolder($this->request->query->all()['folder'] ?? null);
        if (!$folder instanceof FileFolder) {
            return $this->error(t('Unable to find specified folder'), 400);
        }
        $fp = new Checker($folder);
        if (!$fp->canAddFiles()) {
            return $this->error(t("You don't have the permission to upload to %s", $folder->getTreeNodeDisplayName()), 403);
        }
        $files = $this->getIncomingFiles($this->app->make(Incoming::class));
        // a filesystem lists its files in no order of its own
        usort($files, static function (array $a, array $b): int {
            return strnatcasecmp($a['basename'], $b['basename']);
        });
        $transformer = new IncomingFileTransformer($fp, $this->app->make(ValidationService::class), $this->app->make('helper/file'));

        return new Collection($files, $transformer, Resources::RESOURCE_INCOMING_FILES);
    }

    /**
     * @param mixed $treeNodeID what the request names the folder with, if it names one
     */
    private function getDestinationFolder($treeNodeID): ?Node
    {
        if (!$treeNodeID) {
            return (new Filesystem())->getRootFolder();
        }

        return is_scalar($treeNodeID) ? Node::getByID((int) $treeNodeID) : null;
    }

    /**
     * Take away from the incoming directory a file that has just been added to the file manager.
     *
     * The file is in the file manager by now, so a directory that will not let go of its copy is not
     * worth losing the answer over: the answer says the copy is still there instead.
     *
     * @return bool whether the incoming directory holds that file no more
     */
    private function removeFromIncoming(Incoming $incoming, string $filename): bool
    {
        try {
            return (bool) $incoming->getIncomingFilesystem()->delete($incoming->getIncomingPath() . '/' . $filename);
        } catch (FileNotFoundException $x) {
            // somebody else took it away between the import and now, which is what was asked for anyway
            return true;
        } catch (Throwable $x) {
            return false;
        }
    }

    /**
     * Is a name one of the files sitting in the incoming directory?
     *
     * What a client sends is a name and not a path, so it is looked for among the names the directory
     * holds, which is also what the dialog of the file manager offers to pick from.
     */
    private function isInIncomingDirectory(Incoming $incoming, string $filename): bool
    {
        foreach ($this->getIncomingFiles($incoming) as $item) {
            if ($item['basename'] === $filename) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int,array<string,mixed>> what the filesystem says of every file of the incoming directory
     */
    private function getIncomingFiles(Incoming $incoming): array
    {
        $files = [];
        foreach ($incoming->getIncomingFilesystem()->listContents($incoming->getIncomingPath()) as $item) {
            if (($item['type'] ?? '') !== 'dir' && is_string($item['basename'] ?? null) && $item['basename'] !== '') {
                $files[] = $item;
            }
        }

        return $files;
    }

    /**
     * @return mixed NULL if the value hasn't been sent
     */
    private function getPostedValue(string $key)
    {
        $value = $this->request->request->get($key);
        if ($value !== null) {
            return $value;
        }
        if ($this->postedValues === null) {
            $this->postedValues = [];
            if (stripos((string) $this->request->headers->get('Content-Type'), 'json') !== false) {
                $postedValues = json_decode((string) $this->request->getContent(), true);
                if (is_array($postedValues)) {
                    $this->postedValues = $postedValues;
                }
            }
        }

        return $this->postedValues[$key] ?? null;
    }

    /**
     * @OA\Delete(
     *     path="/ccm/api/1.0/files/{fileID}",
     *     tags={"files"},
     *     operationId="deleteFileById",
     *     summary="Delete a file by its ID",
     *     security={
     *         {"authorization": {"files:delete"}}
     *     },
     *     @OA\Parameter(
     *         name="fileID",
     *         in="path",
     *         description="The file to delete, named by UUID, or by ID when the UUID is missing",
     *         required=true,
     *         @OA\Schema(
     *             oneOf={
     *                 @OA\Schema(type="string", format="uuid"),
     *                 @OA\Schema(type="integer", format="int64")
     *             }
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(ref="#/components/schemas/DeletedResponse"),
     *     ),
     *     @OA\Response(
     *         response=403,
     *         description="You do not have the proper permissions to delete this resource."
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="File not found"
     *     ),
     * )
     */
    public function delete($fileID)
    {
        $file = File::getByUUIDOrID($fileID);
        if (!$file) {
            return $this->error(t('File not found'), 404);
        }

        $checker = new Checker($file);
        if (!$checker->canDeleteFile()) {
            return $this->error(t('You do not have access to delete this file.'), 403);
        }

        $file->delete();

        return $this->deleted(Resources::RESOURCE_FILES, $fileID);
    }

    /**
     * @OA\Put(
     *     path="/ccm/api/1.0/files/{fileID}",
     *     tags={"files"},
     *     operationId="updateFileById",
     *     summary="Update a file by its ID",
     *     security={
     *         {"authorization": {"files:update"}}
     *     },
     *     @OA\Parameter(
     *         name="fileID",
     *         in="path",
     *         description="The file to update, named by UUID, or by ID when the UUID is missing",
     *         required=true,
     *         @OA\Schema(
     *             oneOf={
     *                 @OA\Schema(type="string", format="uuid"),
     *                 @OA\Schema(type="integer", format="int64")
     *             }
     *         )
     *     ),
     *     @OA\RequestBody(ref="#/components/requestBodies/UpdatedFile"),
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", ref="#/components/schemas/File")
     *         ),
     *     ),
     *     @OA\Response(
     *         response=403,
     *         description="You do not have the proper permissions to update this resource."
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="File not found"
     *     ),
     * )
     */
    public function update($fileID)
    {
        $file = File::getByUUIDOrID($fileID);
        if (!$file) {
            return $this->error(t('File not found'), 404);
        }

        $checker = new Checker($file);
        if (!$checker->canEditFileProperties()) {
            return $this->error(t('You do not have access to edit this file.'), 403);
        }

        $body = json_decode($this->request->getContent(), true);
        $version = $file->getVersionToModify();
        if (isset($body['title'])) {
            $version->updateTitle($body['title']);
        }
        if (isset($body['description'])) {
            $version->updateDescription($body['description']);
        }
        if (isset($body['tags'])) {
            $version->updateTags($body['tags']);
        }

        if (isset($body['attributes'])) {
            $category = $this->app->make(FileCategory::class);
            $attributeValueMapFactory = $this->app->make(AttributeValueMapFactory::class);
            $attributeMap = $attributeValueMapFactory->createFromRequestData($category, $body['attributes']);
            foreach ($attributeMap->getEntries() as $entry) {
                $version->setAttribute($entry->getAttributeKey(), $entry->getAttributeValue());
            }
        }

        return $this->transform($version->getFile(), new FileTransformer(), Resources::RESOURCE_FILES);
    }

    /**
     * @OA\Post(
     *     path="/ccm/api/1.0/files/{fileID}/move",
     *     tags={"files"},
     *     operationId="moveFileToLocation",
     *     summary="Move a file to a new location",
     *     security={
     *         {"authorization": {"files:update"}}
     *     },
     *     @OA\Parameter(
     *         name="fileID",
     *         in="path",
     *         description="The file to move, named by UUID, or by ID when the UUID is missing",
     *         required=true,
     *         @OA\Schema(
     *             oneOf={
     *                 @OA\Schema(type="string", format="uuid"),
     *                 @OA\Schema(type="integer", format="int64")
     *             }
     *         )
     *     ),
     *     @OA\RequestBody(ref="#/components/requestBodies/MoveFile"),
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", ref="#/components/schemas/File")
     *         ),
     *     ),
     *     @OA\Response(
     *         response=403,
     *         description="You do not have the proper permissions to update this resource."
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="File not found"
     *     ),
     * )
     */
    public function move($fileID)
    {
        $file = File::getByUUIDOrID($fileID);
        if (!$file) {
            return $this->error(t('File not found'), 404);
        }

        $fileNode = $file->getFileNodeObject();
        if ($fileNode) {
            $checker = new Checker($fileNode);
            if (!$checker->canEditTreeNode()) {
                return $this->error(t('You are not allowed to move this file.'), 403);
            }
        } else {
            return $this->error(t('Invalid source file object.'), 404);
        }

        $folderID = $this->request->request->get('folder');
        $destNode = Node::getByID($folderID);
        if ($destNode) {
            $checker = new Checker($destNode);
            if (!$checker->canAddTreeSubNode()) {
                return $this->error(t('You are not allowed to move files to this location.'), 403);
            }
        }

        $folder = null;
        if ($folderID) {
            $folder = FileFolder::getByID($folderID);
        }
        if (!$folder instanceof FileFolder) {
            return $this->error(t('Unable to find specified folder'), 400);
        }
        $fp = new Checker($folder);
        if (!$fp->canAddFileType($file->getExtension())) {
            return $this->error(t('You do not have access to move this file to the specified location.'), 403);
        }

        $fileNode->move($folder);

        return $this->transform($file, new FileTransformer(), Resources::RESOURCE_FILES);
    }
}
