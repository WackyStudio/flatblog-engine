<?php
namespace WackyStudio\Flatblog\Exceptions;

/**
 * A post's settings.yml lacks a required key (PostEntityFactory::REQUIRED).
 * Catch this to catch them all: the subclasses only group some of the keys.
 */
class PostIsMissingSettingException extends \RuntimeException
{

}
