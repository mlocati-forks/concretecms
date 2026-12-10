<?php

declare(strict_types=1);

namespace Concrete\Core\Api\Fractal\Transformer;

use Carbon\Carbon;
use Concrete\Core\Api\Model\IncomingFile as IncomingFileModel;
use Concrete\Core\File\Service\File as FileService;
use Concrete\Core\File\ValidationService;
use Concrete\Core\Permission\Checker;
use League\Fractal\TransformerAbstract;

defined('C5_EXECUTE') or die('Access Denied.');

class IncomingFileTransformer extends TransformerAbstract
{
    /**
     * @var \Concrete\Core\Permission\Checker
     */
    private $folderPermissions;

    /**
     * @var \Concrete\Core\File\ValidationService
     */
    private $validationService;

    /**
     * @var \Concrete\Core\File\Service\File
     */
    private $fileService;

    /**
     * @param \Concrete\Core\Permission\Checker $folderPermissions the permissions of the folder the files would be added to
     */
    public function __construct(Checker $folderPermissions, ValidationService $validationService, FileService $fileService)
    {
        $this->folderPermissions = $folderPermissions;
        $this->validationService = $validationService;
        $this->fileService = $fileService;
    }

    /**
     * @param array<string,mixed> $file what the filesystem of the incoming directory says of a file
     *
     * @return array<string,mixed>
     */
    public function transform(array $file): array
    {
        $name = (string) ($file['basename'] ?? '');
        $size = $file['size'] ?? null;
        $timestamp = $file['timestamp'] ?? null;

        $model = new IncomingFileModel();
        $model->name = $name;
        $model->size = is_numeric($size) ? (int) $size : null;
        $model->date_modified = is_numeric($timestamp) ? Carbon::createFromTimestamp((int) $timestamp)->toAtomString() : null;
        // the same two questions POST /files asks before taking the file
        $model->can_be_added = $this->validationService->extension($name) && (bool) $this->folderPermissions->canAddFileType($this->fileService->getExtension($name));

        return $model->jsonSerialize();
    }
}
