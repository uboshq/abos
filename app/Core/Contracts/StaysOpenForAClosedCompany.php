<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ টোকেনের দরজা যা স্থগিত/বন্ধ কোম্পানিতেও খোলে — কেবল সেখানে যেখানে বাইরের মানুষের নিজের অধিকার আছে, যেমন ডিপোর
 *   দেওয়া "হ্যাঁ" তুলে নেওয়া (আন্তর্জাতিক নিয়ম: সম্মতি তুলে নেওয়ার পথ সবসময় খোলা; CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⛔ দরজা খোলে, কাজ খোলে না: নতুন কিছু দেওয়া (নতুন "হ্যাঁ") কন্ট্রোলার নিজে আটকায় ([[RefuseSwitchedOffScreens::companyIsOpen()]])।
 *   মডিউলের সুইচ, লাইসেন্স আর টোকেনের নিজের মেয়াদ-বাতিল আগের মতোই ([[\App\Http\Middleware\TokenDoor]])।
 */
interface StaysOpenForAClosedCompany extends OpensByToken
{
}
