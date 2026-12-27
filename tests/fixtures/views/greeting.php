<?php

declare(strict_types=1);

/** @var \GouveaTech\Mvc\View\RenderContext $context */
$title = $context->get('title');
?>
<h1><?= $context->text(is_string($title) ? $title : null) ?></h1>
