import React from "react";

const InputField = ({ type, placeholder, icon }) => {
  return (
    <div className="input-wrapper">
      <input
        type={type}
        placeholder={placeholder}
        className="input-field"
        required
      />
      {icon && <i>{icon}</i>}
    </div>
  );
};

export default InputField;