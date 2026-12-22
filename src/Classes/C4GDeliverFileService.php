<?php
/*
 * This file is part of con4gis, the gis-kit for Contao CMS.
 * @package con4gis
 * @author con4gis contributors (see "authors.md")
 * @license LGPL-3.0-or-later
 * @copyright (c) 2010-2026, by Küstenschmiede GmbH Software & Design
 * @link https://www.con4gis.org
 */

namespace con4gis\CoreBundle\Classes;

class C4GDeliverFileService
{
    public static function createStoredPath(string $file, string $uniqueFileName): string
    {
        self::assertRelativeFilePath($file);

        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/D', $uniqueFileName)) {
            throw new \InvalidArgumentException('Invalid stored file name.');
        }

        return dirname($file) . '/' . $uniqueFileName;
    }

    public static function createSignature(string $relativePath, string $originalFileName, string $encryptionKey): string
    {
        self::assertRelativeFilePath($relativePath);

        if ('' === $encryptionKey || '' === $originalFileName || basename($originalFileName) !== $originalFileName || str_contains($originalFileName, "\0")) {
            throw new \InvalidArgumentException('Invalid signature input.');
        }

        return hash_hmac('sha256', $relativePath . "\0" . $originalFileName, $encryptionKey);
    }

    public static function hasValidSignature(string $relativePath, string $originalFileName, string $signature, string $encryptionKey): bool
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $signature)) {
            return false;
        }

        try {
            $expectedSignature = self::createSignature($relativePath, $originalFileName, $encryptionKey);
        } catch (\InvalidArgumentException $exception) {
            return false;
        }

        return hash_equals($expectedSignature, $signature);
    }

    public static function resolveFile(string $projectDir, string $relativePath): ?string
    {
        try {
            self::assertRelativeFilePath($relativePath);
        } catch (\InvalidArgumentException $exception) {
            return null;
        }

        $filesRoot = self::getFilesRoot($projectDir);
        if (null === $filesRoot) {
            return null;
        }

        $filePath = $projectDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $realFilePath = realpath($filePath);
        if (false === $realFilePath || !is_file($realFilePath) || !self::isWithinDirectory($realFilePath, $filesRoot)) {
            return null;
        }

        return $realFilePath;
    }

    public static function prepareUploadDirectory(string $projectDir, string $relativeDirectory): string
    {
        $filesRoot = self::getFilesRoot($projectDir);
        if (null === $filesRoot) {
            throw new \RuntimeException('The Contao files directory is not available.');
        }

        $segments = self::getFilesPathSegments($relativeDirectory);
        $currentPath = $filesRoot;

        foreach ($segments as $segment) {
            $candidatePath = $currentPath . DIRECTORY_SEPARATOR . $segment;

            if (!file_exists($candidatePath) && !is_link($candidatePath) && !@mkdir($candidatePath, 0777)) {
                throw new \RuntimeException('Could not create the upload directory.');
            }

            $realPath = realpath($candidatePath);
            if (false === $realPath || !is_dir($realPath) || !self::isWithinDirectory($realPath, $filesRoot)) {
                throw new \RuntimeException('The upload directory is outside the Contao files directory.');
            }

            $currentPath = $realPath;
        }

        return $currentPath;
    }

    private static function assertRelativeFilePath(string $path): void
    {
        $segments = self::getFilesPathSegments($path);
        if (empty($segments)) {
            throw new \InvalidArgumentException('The file path must point to a file below the files directory.');
        }
    }

    private static function getFilesPathSegments(string $path): array
    {
        if ('' === $path || str_contains($path, "\0") || str_contains($path, '\\') || !str_starts_with($path, 'files')) {
            throw new \InvalidArgumentException('The path must be relative to the Contao files directory.');
        }

        if ('files' === $path) {
            return [];
        }

        if (!str_starts_with($path, 'files/')) {
            throw new \InvalidArgumentException('The path must be relative to the Contao files directory.');
        }

        $segments = explode('/', substr($path, strlen('files/')));
        foreach ($segments as $segment) {
            if ('' === $segment || '.' === $segment || '..' === $segment) {
                throw new \InvalidArgumentException('The path contains an invalid segment.');
            }
        }

        return $segments;
    }

    private static function getFilesRoot(string $projectDir): ?string
    {
        $projectRoot = realpath($projectDir);
        if (false === $projectRoot || !is_dir($projectRoot)) {
            return null;
        }

        $expectedFilesRoot = rtrim($projectRoot, DIRECTORY_SEPARATOR);
        if ('' === $expectedFilesRoot) {
            $expectedFilesRoot = DIRECTORY_SEPARATOR;
        }
        $expectedFilesRoot .= DIRECTORY_SEPARATOR . 'files';

        $filesRoot = realpath($expectedFilesRoot);
        if (false === $filesRoot || !is_dir($filesRoot) || $expectedFilesRoot !== $filesRoot) {
            return null;
        }

        return $filesRoot;
    }

    private static function isWithinDirectory(string $path, string $directory): bool
    {
        $directory = rtrim($directory, DIRECTORY_SEPARATOR);

        return str_starts_with($path, $directory . DIRECTORY_SEPARATOR);
    }
}