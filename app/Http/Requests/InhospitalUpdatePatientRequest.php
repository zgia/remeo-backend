<?php

declare(strict_types=1);

namespace App\Http\Requests;

class InhospitalUpdatePatientRequest extends RegistryRequest
{
    /**
     * @return array<string,mixed>
     */
    protected function defaults(): array
    {
        return [
            'realname' => '',
            'age'      => 0,
            'idcard'   => '',
            'gender'   => 0,
            'hospcode' => '',
            'hospday'  => '',
            'mobile'   => '',
            'linkman'  => '',
            'linkrel'  => '',
            'mobile2'  => '',
            'linkman2' => '',
            'linkrel2' => '',
            'mobile3'  => '',
            'linkman3' => '',
            'linkrel3' => '',
            'remark'   => '',
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function rules(): array
    {
        return [
            'realname' => ['string'],
            'age'      => ['integer', 'min:0'],
            'idcard'   => ['string'],
            'gender'   => ['integer'],
            'hospcode' => ['string'],
            'hospday'  => ['string'],
            'mobile'   => ['string'],
            'linkman'  => ['string'],
            'linkrel'  => ['string'],
            'mobile2'  => ['string'],
            'linkman2' => ['string'],
            'linkrel2' => ['string'],
            'mobile3'  => ['string'],
            'linkman3' => ['string'],
            'linkrel3' => ['string'],
            // 备注可以输入更多信息，限制单条不超过 5000 字符，与 TEXT 字段容量匹配。
            'remark' => ['string', 'max:5000'],
        ];
    }
}
