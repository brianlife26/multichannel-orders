<?php

test('打開網站首頁會轉到官網下單頁', function () {
    $this->get('/')->assertRedirectToRoute('storefront.checkout');
});
