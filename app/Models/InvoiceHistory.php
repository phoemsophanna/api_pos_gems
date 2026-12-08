<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InvoiceHistory extends Model
{
    use HasFactory;
    protected $fillable = [
        "orderId",
        "invoiceNumber",
        "shopName",
        "shopAddress",
        "shopPhone",
        "date",
        "cashier",
        "billToName",
        "billToAddress",
        "billToPhone",
        "receive",
        "receiveKhr",
        "items",
        "subtotal",
        "shippingFee",
        "discount",
        "tax",
        "taxPer",
        "total",
        "remainDue",
        "paymentMethod",
        "amountPaid",
        "amountPaidKhr",
        "change",
        "changeKhr",
        "discountType",
        "isPrintInvoice",
        "isPrintReceipt",
        "issueById"
    ];
}
