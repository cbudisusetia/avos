<x-field name="name" :label="__('Site name')" :value="$site->name" required/>
<x-field name="city" :label="__('City')" :value="$site->city"/>
<x-field name="address" type="textarea" class="full" :label="__('Address')" :value="$site->address" required/>
<x-field name="pic_name" :label="__('PIC name')" :value="$site->pic_name"/>
<x-field name="pic_phone" :label="__('PIC phone')" :value="$site->pic_phone"/>
<x-field name="pic_email" type="email" :label="__('PIC email')" :value="$site->pic_email"/>
