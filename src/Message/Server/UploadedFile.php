<?php

declare(strict_types=1);

/**
 * This file is part of slick/http
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Slick\Http\Message\Server;

use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileInterface;
use Slick\Http\Message\Exception\InvalidArgumentException;
use Slick\Http\Message\Exception\RuntimeException;
use Slick\Http\Message\Stream\FileStream;

/**
 * UploadedFile
 *
 * @package Slick\Http\Message\Server
*/
final class UploadedFile implements UploadedFileInterface
{
    /**
     * @var StreamInterface|null
     */
    private ?StreamInterface $stream = null;

    /**
     * @var int
     */
    private int $size = 0;

    /**
     * @var int
     */
    private int $error;

    /**
     * @var string|null
     */
    private ?string $clientName;

    /**
     * @var null|string
     */
    private ?string $mediaType;

    /**
     * @var string
     */
    private ?string $tmpFile = null;

    /**
     * @var bool
     */
    private bool $moved = false;

    /**
     * Creates an UploadedFile
     *
     * @param StreamInterface $stream
     */
    private function __construct(StreamInterface $stream)
    {
        $this->stream = $stream;
    }

    /**
     * Creates an uploaded file from PHP's $_FILE upload data
     *
     * @param array{tmp_name: string, size: int, error: int, name: ?string, type: ?string} $fileUploadData
     *
     * @return UploadedFile
     */
    public static function create(array $fileUploadData): UploadedFile
    {
        $uploadedFile = new UploadedFile(new FileStream($fileUploadData['tmp_name']));
        $uploadedFile->size = (int) $fileUploadData['size'];
        $uploadedFile->error = $fileUploadData['error'];
        $uploadedFile->clientName = $fileUploadData['name'];
        $uploadedFile->mediaType = $fileUploadData['type'];
        $uploadedFile->tmpFile = $fileUploadData['tmp_name'];

        return $uploadedFile;
    }

    /**
     * Creates an uploaded file from a stream
     *
     * It does not have to come from an HTTP upload: moveTo() writes the stream to the target.
     *
     * @param StreamInterface $stream
     * @param int|null $size The size in bytes; taken from the stream when null
     * @param int $error One of PHP's UPLOAD_ERR_XXX constants
     * @param string|null $clientName
     * @param string|null $mediaType
     *
     * @return UploadedFile
     *
     * @throws InvalidArgumentException if the stream is not readable
     */
    public static function fromStream(
        StreamInterface $stream,
        ?int $size = null,
        int $error = \UPLOAD_ERR_OK,
        ?string $clientName = null,
        ?string $mediaType = null
    ): UploadedFile {
        if ($error === \UPLOAD_ERR_OK && !$stream->isReadable()) {
            throw new InvalidArgumentException(
                "Cannot create uploaded file: the stream is not readable."
            );
        }

        $uploadedFile = new UploadedFile($stream);
        $uploadedFile->size = $size ?? $stream->getSize() ?? 0;
        $uploadedFile->error = $error;
        $uploadedFile->clientName = $clientName;
        $uploadedFile->mediaType = $mediaType;

        if ($error !== \UPLOAD_ERR_OK) {
            $uploadedFile->stream = null;
        }

        return $uploadedFile;
    }

    /**
     * Retrieve a stream representing the uploaded file.
     *
     * @return StreamInterface Stream representation of the uploaded file.
     *
     * @throws RuntimeException in cases when no stream is available
     */
    public function getStream(): StreamInterface
    {
        if (!$this->stream) {
            throw new RuntimeException(
                "The uploaded file stream is no longer available."
            );
        }
        return $this->stream;
    }

    /**
     * Retrieve the file size.
     *
     * @return int The file size in bytes
     */
    public function getSize(): int
    {
        return $this->size;
    }

    /**
     * Retrieve the error associated with the uploaded file.
     *
     * If the file was uploaded successfully, this method will return
     * UPLOAD_ERR_OK.
     *
     * @see http://php.net/manual/en/features.file-upload.errors.php
     *
     * @return int One of PHP's UPLOAD_ERR_XXX constants.
     */
    public function getError(): int
    {
        return $this->error;
    }

    /**
     * Retrieve the filename sent by the client.
     *
     * Do not trust the value returned by this method. A client could send
     * a malicious filename with the intention to corrupt or hack your
     * application.
     *
     * @return null|string The filename sent by the client or null if none
     *     was provided.
     */
    public function getClientFilename(): ?string
    {
        return $this->clientName;
    }

    /**
     * Retrieve the media type sent by the client.
     *
     * Do not trust the value returned by this method. A client could send
     * a malicious media type with the intention to corrupt or hack your
     * application.
     *
     * @return null|string The media type sent by the client or null if none
     *     was provided.
     */
    public function getClientMediaType(): ?string
    {
        return $this->mediaType;
    }

    /**
     * Move the uploaded file to a new location.
     *
     * $targetPath may be an absolute path, or a relative path. If it is a
     * relative path, resolution should be the same as used by PHP's rename()
     * function.
     *
     * The original file or stream will be removed on completion.
     *
     * If this method is called more than once, any subsequent calls will raise
     * an exception.
     *
     * @see http://php.net/is_uploaded_file
     * @see http://php.net/move_uploaded_file
     *
     * @param string $targetPath Path to which to move the uploaded file.
     *
     * @throws InvalidArgumentException if the $targetPath specified is invalid.
     * @throws RuntimeException on any error during the move operation, or on
     *     the second or subsequent call to the method.
     */
    public function moveTo(string $targetPath): void
    {
        $this->checkMoved();
        $this->checkTargetDirExists($targetPath);

        if ($this->tmpFile === null) {
            $this->writeStreamTo($targetPath);
            return;
        }

        $this->checkUpload($this->tmpFile);

        $exception = null;
        set_error_handler(function (int $number, string $error) use (&$exception): bool {
            $exception = new RuntimeException(
                "Cannot move uploaded file: ($number) $error"
            );
            return true;
        });

        move_uploaded_file($this->tmpFile, $targetPath);
        restore_error_handler();

        if ($exception instanceof RuntimeException) {
            throw $exception;
        }

        $this->stream = null;
        $this->moved = true;
    }

    /**
     * Writes the stream to the target path
     *
     * @param string $targetPath
     */
    private function writeStreamTo(string $targetPath): void
    {
        $source = $this->getStream();
        $target = @fopen($targetPath, 'wb');
        if ($target === false) {
            throw new RuntimeException("Cannot move uploaded file: could not write to the target.");
        }

        if ($source->isSeekable()) {
            $source->rewind();
        }

        while (!$source->eof()) {
            $chunk = $source->read(8192);
            if (fwrite($target, $chunk) !== \strlen($chunk)) {
                fclose($target);
                throw new RuntimeException("Cannot move uploaded file: could not write to the target.");
            }
        }

        fclose($target);
        $source->close();
        $this->stream = null;
        $this->moved = true;
    }

    /**
     * Check if the current file is already moved
     */
    private function checkMoved(): void
    {
        if ($this->moved) {
            throw new RuntimeException(
                "Uploaded file has already been move."
            );
        }
    }

    /**
     * Check if the target directory exists
     *
     * @param string $targetPath
     */
    private function checkTargetDirExists(string $targetPath): void
    {
        if (!is_dir(\dirname($targetPath))) {
            throw new InvalidArgumentException(
                "Cannot move uploaded file: target directory dos not exists."
            );
        }
    }

    /**
     * Checks if upload was successful
     *
     * @param string $tmpFile
     */
    private function checkUpload(string $tmpFile): void
    {
        if (!is_uploaded_file($tmpFile)) {
            throw new RuntimeException(
                "Cannot move uploaded file: the client file was not uploaded."
            );
        }
    }
}
