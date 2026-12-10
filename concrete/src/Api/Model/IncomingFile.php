<?php

declare(strict_types=1);

namespace Concrete\Core\Api\Model;

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * @OA\Schema(
 *     title="IncomingFile",
 *     description="A file the administrators of this site have put in the incoming directory of its default storage location"
 * )
 */
class IncomingFile implements \JsonSerializable
{
    /**
     * @OA\Property(title="File name", description="What POST /files takes as incoming_filename")
     *
     * @var string
     */
    public $name;

    /**
     * @OA\Property(format="int64", title="Size", description="Size of the file in bytes, NULL where the storage location does not say it")
     *
     * @var int|null
     */
    public $size;

    /**
     * @OA\Property(format="date-time", title="Date modified", description="When the file was last written, NULL where the storage location does not say it")
     *
     * @var string|null
     */
    public $date_modified;

    /**
     * @OA\Property(title="Can be added?", description="Whether the folder the request names takes a file of this extension")
     *
     * @var bool
     */
    public $can_be_added;

    /**
     * {@inheritdoc}
     *
     * @see \JsonSerializable::jsonSerialize()
     *
     * @return array<string,mixed>
     */
    public function jsonSerialize(): array
    {
        return (array) $this;
    }
}
