<?php

/** @var \yii\web\View $this */

echo $this->render('_item');
echo $this->render('//layouts/main');

echo $this->render('_missing');
echo $this->render('//layouts/missing');

// Skipped
echo $this->render('/layouts/main');
echo $this->render('/site/missing');
